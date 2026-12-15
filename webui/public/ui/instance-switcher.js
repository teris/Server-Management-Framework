(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {
    var select = document.getElementById("smf-instance-switcher");
    if (!select) {
      return;
    }
    select.addEventListener("change", function () {
      var url = new URL(window.location.href);
      var type = select.getAttribute("data-provider-type") || url.searchParams.get("route") || "";
      if (type) {
        url.searchParams.set("route", type);
      }
      url.searchParams.set("instance", select.value);
      window.location.assign(url.pathname + url.search + url.hash);
    });
  });
})();
