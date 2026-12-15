(function () {
  "use strict";

  document.addEventListener("click", function (event) {
    var button = event.target.closest("button[data-confirm]");
    if (!button) {
      return;
    }
    var form = button.closest("form");
    if (!form) {
      return;
    }
    var message = button.getAttribute("data-confirm") || "";
    if (message && !window.confirm(message)) {
      event.preventDefault();
      return;
    }
    var input = form.querySelector('input[name="confirm"]');
    if (!input) {
      input = document.createElement("input");
      input.type = "hidden";
      input.name = "confirm";
      form.appendChild(input);
    }
    input.value = "1";
  });
})();
