(function () {
  "use strict";

  function providerFromLocation() {
    try {
      return new URL(window.location.href).searchParams.get("provider") || "";
    } catch (e) {
      return "";
    }
  }

  function goWithParams(updates) {
    var url = new URL(window.location.href);
    url.searchParams.set("route", "setup");
    var provider = providerFromLocation();
    if (provider) {
      url.searchParams.set("provider", provider);
    }
    Object.keys(updates).forEach(function (key) {
      if (updates[key] === null || updates[key] === "") {
        url.searchParams.delete(key);
      } else {
        url.searchParams.set(key, updates[key]);
      }
    });
    url.searchParams.delete("step");
    window.location.assign(url.pathname + url.search + url.hash);
  }

  document.addEventListener("DOMContentLoaded", function () {
    var protocol = document.getElementById("connection-protocol");
    if (protocol) {
      protocol.addEventListener("change", function () {
        var params = { protocol: protocol.value };
        if (protocol.value !== "ssh") {
          params.ssh_auth = null;
        }
        goWithParams(params);
      });
    }

    var method = document.getElementById("ssh-auth-method");
    if (method) {
      method.addEventListener("change", function () {
        goWithParams({
          protocol: "ssh",
          ssh_auth: method.value,
        });
      });
    }

    var form = document.getElementById("connection-wizard-form");
    var action = document.getElementById("connection-wizard-action");
    var probe = document.getElementById("probe-ssh-button");
    if (form && action && probe) {
      probe.addEventListener("click", function () {
        action.value = "probe_ssh";
      });
    }
  });
})();
