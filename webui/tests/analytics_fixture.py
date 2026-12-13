"""Deterministic OpenSearch REST fixture; no real service or provider mutations."""

import copy
import datetime as dt
import fnmatch
import json
import subprocess
import urllib.parse
from contextlib import closing

from workspace_fixture import PHP, ROOT, FixtureHandler


def values(doc, field):
    value = doc
    for part in field.split("."):
        if not isinstance(value, dict):
            return []
        value = value.get(part)
    return value if isinstance(value, list) else ([] if value is None else [value])


def match(doc, query):
    if "match_all" in query:
        return True
    if "bool" in query:
        spec = query["bool"]
        return (
            all(match(doc, q) for q in spec.get("filter", []))
            and not any(match(doc, q) for q in spec.get("must_not", []))
            and (not spec.get("should") or any(match(doc, q) for q in spec["should"]))
        )
    if "nested" in query:
        spec = query["nested"]
        return any(
            match({spec["path"]: item}, spec["query"])
            for item in values(doc, spec["path"])
        )
    for operation in ("term", "terms", "exists", "range", "wildcard"):
        if operation not in query:
            continue
        if operation == "exists":
            return bool(values(doc, query[operation]["field"]))
        field, target = next(iter(query[operation].items()))
        actual = values(doc, field)
        if operation == "term":
            return target in actual
        if operation == "terms":
            return any(value in target for value in actual)
        if operation == "wildcard":
            return any(
                fnmatch.fnmatch(str(value).lower(), target["value"].lower())
                for value in actual
            )
        comparisons = {
            "gte": lambda a, b: a >= b,
            "lte": lambda a, b: a <= b,
            "lt": lambda a, b: a < b,
            "gt": lambda a, b: a > b,
        }
        return any(
            all(comparisons[op](value, bound) for op, bound in target.items())
            for value in actual
        )
    raise AssertionError(query)


def aggregate(docs, specs):
    result = {}
    for name, spec in specs.items():
        children = spec.get("aggs", {})
        if "sum" in spec or "max" in spec:
            op = "sum" if "sum" in spec else "max"
            nums = [value for doc in docs for value in values(doc, spec[op]["field"])]
            result[name] = {
                "value": sum(nums) if op == "sum" else max(nums, default=None)
            }
        elif "filter" in spec or "nested" in spec or "reverse_nested" in spec:
            if "filter" in spec:
                selected = [d for d in docs if match(d, spec["filter"])]
            elif "nested" in spec:
                path = spec["nested"]["path"]
                selected = [
                    {path: item, "_parent": i}
                    for i, d in enumerate(docs)
                    for item in values(d, path)
                ]
            else:
                selected = [{"_id": i} for i in {d["_parent"] for d in docs}]
            result[name] = {"doc_count": len(selected)} | aggregate(selected, children)
        elif "top_hits" in spec:
            s = spec["top_hits"]
            ordered = docs
            if s.get("sort"):
                field, direction = next(iter(s["sort"][0].items()))
                ordered = sorted(
                    docs, key=lambda d: values(d, field)[0], reverse=direction == "desc"
                )
            result[name] = {
                "hits": {
                    "hits": [
                        {"fields": {f: values(d, f) for f in s.get("fields", [])}}
                        for d in ordered[: s.get("size", 1)]
                    ]
                }
            }
        else:
            composite = "composite" in spec
            date = "date_histogram" in spec
            if composite:
                key, detail = next(iter(spec["composite"]["sources"][0].items()))
                field = detail["terms"]["field"]
                size = spec["composite"]["size"]
            elif date:
                field = spec["date_histogram"]["field"]
                size = 10000
            else:
                field = spec["terms"]["field"]
                size = spec["terms"].get("size", 10)
            groups = {}
            for doc in docs:
                for value in set(values(doc, field)):
                    if date:
                        value = int(
                            dt.datetime.fromisoformat(value)
                            .replace(hour=0, minute=0, second=0, microsecond=0)
                            .timestamp()
                            * 1000
                        )
                    groups.setdefault(value, []).append(doc)
            keys = (
                sorted(groups)
                if composite or date
                else sorted(groups, key=lambda v: (-len(groups[v]), str(v)))
            )
            if composite and spec["composite"].get("after"):
                keys = [v for v in keys if v > spec["composite"]["after"][key]]
            buckets = [
                {"key": {key: v} if composite else v, "doc_count": len(groups[v])}
                | aggregate(groups[v], children)
                for v in keys[:size]
            ]
            if not composite and not date and spec["terms"].get("order"):
                order, direction = next(iter(spec["terms"]["order"].items()))
                buckets.sort(
                    key=lambda b: b.get(order, {}).get("value", 0),
                    reverse=direction == "desc",
                )
            result[name] = {"buckets": buckets, "doc_count_error_upper_bound": 0}
            if composite and buckets:
                result[name]["after_key"] = buckets[-1]["key"]
    return result


class AnalyticsHandler(FixtureHandler):
    def answer(self):
        path = urllib.parse.unquote(urllib.parse.urlsplit(self.path).path)
        if not path.startswith("/search/"):
            return super().answer()
        body = self.rfile.read(int(self.headers.get("Content-Length", 0))).decode()
        request = json.loads(body) if body else {}
        self.server.requests.append(
            {"method": self.command, "path": path, "body": body}
        )
        status = 200
        if self.server.search_forbidden:
            result = {"error": "forbidden"}
            status = 403
        elif path.endswith("/_search/point_in_time"):
            pattern = path[len("/search/") :].split("/")[0]
            kind = next(
                name
                for name, index in self.server.search_indices.items()
                if index == pattern
            )
            token = "pit-" + str(len(self.server.scrolls))
            self.server.scrolls[token] = copy.deepcopy(self.server.search_docs[kind])
            result = {"pit_id": token}
        elif path == "/search/_search":
            docs = [
                d
                for d in self.server.scrolls[request["pit"]["id"]]
                if match(d, request["query"])
            ]
            docs = sorted(
                docs,
                key=lambda d: str(
                    values(d, "id")[0]
                    if values(d, "id")
                    else values(d, "event_id")[0]
                    if values(d, "event_id")
                    else values(d, "order_id")[0]
                ),
            )
            if request.get("search_after"):
                docs = [
                    d
                    for d in docs
                    if str(d.get("id", d.get("event_id", d.get("order_id"))))
                    > request["search_after"][-1]
                ]
            size = request["size"]
            fields = request["fields"]
            result = {
                "pit_id": request["pit"]["id"],
                "hits": {
                    "total": {"value": len(docs)},
                    "hits": [
                        {
                            "fields": {f: values(d, f) for f in fields},
                            "sort": [
                                "fixture",
                                str(d.get("id", d.get("event_id", d.get("order_id")))),
                            ],
                        }
                        for d in docs[:size]
                    ],
                },
            }
        elif path == "/search/_search/scroll":
            docs, fields, size, offset = self.server.scrolls[request["scroll_id"]]
            page = docs[offset : offset + size]
            self.server.scrolls[request["scroll_id"]] = (
                docs,
                fields,
                size,
                offset + size,
            )
            result = {
                "_scroll_id": request["scroll_id"],
                "hits": {
                    "total": {"value": len(docs)},
                    "hits": [
                        {"fields": {f: values(d, f) for f in fields}} for d in page
                    ],
                },
            }
        else:
            pattern, operation = path[len("/search/") :].rsplit("/", 1)
            kind = next(
                (
                    name
                    for name, index in self.server.search_indices.items()
                    if pattern == index or fnmatch.fnmatch(index, pattern)
                ),
                None,
            )
            if kind is None or kind in self.server.missing_datasets:
                result = {"error": "index_not_found_exception"}
                status = 404
            elif operation == "_mapping":
                result = {
                    self.server.search_indices[kind]: {
                        "mappings": {"properties": self.server.search_mappings[kind]}
                    }
                }
            elif operation == "_search":
                docs = [
                    d
                    for d in self.server.search_docs[kind]
                    if match(d, request.get("query", {"match_all": {}}))
                ]
                size = request.get("size", 10)
                fields = request.get("fields", [])
                result = {
                    "hits": {
                        "total": {"value": len(docs)},
                        "hits": [
                            {"fields": {f: values(d, f) for f in fields}}
                            for d in docs[:size]
                        ],
                    },
                    "aggregations": aggregate(docs, request.get("aggs", {})),
                }
                if "scroll=" in self.path:
                    token = "scroll-" + str(len(self.server.scrolls))
                    self.server.scrolls[token] = docs, fields, size, size
                    result["_scroll_id"] = token
            else:
                raise AssertionError((path, request))
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.end_headers()
        self.wfile.write(json.dumps(result).encode())

    do_GET = do_POST = do_DELETE = do_PUT = do_PATCH = answer


def enable_analytics(app):
    server = app.fixture
    server.RequestHandlerClass = AnalyticsHandler
    server.search_forbidden = False
    server.missing_datasets = set()
    server.scrolls = {}
    server.search_indices = {
        "searches": "shop-searches-2026",
        "orders": "shop-orders-2026",
        "prices": "shop-price-history-2026",
        "products": "sw_product",
    }

    def fields(**types):
        return {key: {"type": value} for key, value in types.items()}

    event = fields(
        timestamp="date",
        tenant="keyword",
        category_id="keyword",
        manufacturer_id="keyword",
    )
    server.search_mappings = {
        "searches": event
        | fields(
            event_id="keyword",
            query="keyword",
            hits_count="long",
            converted="boolean",
            sku="keyword",
        ),
        "orders": event
        | fields(
            order_id="keyword",
            amount_total="double",
            currency="keyword",
            state="keyword",
        )
        | {
            "line_items": {
                "type": "nested",
                "properties": fields(
                    sku="keyword",
                    name="keyword",
                    quantity="long",
                    total_price="double",
                    category_id="keyword",
                    manufacturer_id="keyword",
                ),
            }
        },
        "prices": event
        | fields(
            event_id="keyword",
            sku="keyword",
            name="keyword",
            old_price="double",
            new_price="double",
            currency="keyword",
        ),
        "products": fields(
            tenant="keyword",
            id="keyword",
            productNumber="keyword",
            name="keyword",
            availableStock="long",
            categoryIds="keyword",
            manufacturerId="keyword",
        ),
    }
    now = (dt.datetime.now(dt.UTC) - dt.timedelta(seconds=120)).isoformat()
    base = {
        "timestamp": now,
        "tenant": "a",
        "category_id": "c1",
        "manufacturer_id": "m1",
    }
    server.search_docs = {
        "searches": [
            base
            | {
                "event_id": str(i),
                "query": "coffee" if i % 2 else "tea",
                "hits_count": i % 2,
                "converted": i % 2 == 1,
                "sku": "SKU-A",
            }
            for i in range(4)
        ],
        "orders": [
            base
            | {
                "order_id": "1",
                "amount_total": 150,
                "currency": "EUR",
                "state": "paid",
                "line_items": [
                    {
                        "sku": "SKU-A",
                        "name": "Coffee",
                        "quantity": 2,
                        "total_price": 100,
                        "category_id": "c1",
                        "manufacturer_id": "m1",
                    },
                    {
                        "sku": "SKU-B",
                        "name": "Tea",
                        "quantity": 1,
                        "total_price": 50,
                        "category_id": "c2",
                        "manufacturer_id": "m2",
                    },
                ],
            },
            base
            | {
                "order_id": "2",
                "amount_total": 900,
                "currency": "EUR",
                "state": "cancelled",
                "line_items": [],
            },
        ],
        "prices": [
            base
            | {
                "event_id": "p1",
                "sku": "SKU-A",
                "name": "=FORMULA",
                "old_price": 40,
                "new_price": 50,
                "currency": "EUR",
            }
        ],
        "products": [
            {
                "tenant": "a",
                "id": str(i),
                "productNumber": "SKU-A",
                "name": "Coffee",
                "availableStock": 2,
                "categoryIds": ["c" + str(i)],
                "manufacturerId": "m1",
            }
            for i in range(205)
        ]
        + [
            {
                "tenant": "b",
                "id": "secret",
                "productNumber": "SECRET",
                "name": "Hidden",
                "availableStock": 1,
                "categoryIds": ["private"],
                "manufacturerId": "private",
            }
        ],
    }
    app.config["providers"]["opensearch"] = {
        "enabled": True,
        "endpoint": f"http://127.0.0.1:{server.server_port}/search",
        "auth": {"username": "fixture", "password": "fixture"},
    }
    app.config_path.write_text(json.dumps(app.config))
    subprocess.run(
        [PHP, "webui/bin/analytics-init.php", "admin"],
        cwd=ROOT,
        env=app.env,
        check=True,
        capture_output=True,
    )
    # Apply an immutable scope to every dataset. Source A must never see tenant B.
    import sqlite3

    with closing(sqlite3.connect(app.directory / "webui.sqlite3")) as db, db:
        config = json.loads(
            db.execute("SELECT config_json FROM webui_analytics_sources").fetchone()[0]
        )
        for dataset in config["datasets"].values():
            dataset["scope"] = {"mode": "term", "field": "tenant", "values": ["a"]}
        db.execute(
            "UPDATE webui_analytics_sources SET config_json=?", [json.dumps(config)]
        )
    return copy.deepcopy(config)
