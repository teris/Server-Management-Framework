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

  function toast(message) {
    if (window.Smf && typeof window.Smf.toast === "function") {
      window.Smf.toast(message);
    }
  }

  function t(key) {
    return window.Smf && typeof window.Smf.t === "function" ? window.Smf.t(key) : key;
  }

  async function saveLabel(field) {
    if (!field || !field.dataset.instanceLabel) {
      return;
    }
    var runtimeKey = field.dataset.instanceLabel;
    var value = String(field.value || "").trim();
    var patch = {};
    patch[runtimeKey] = value;
    if (!window.Smf || typeof window.Smf.savePreferences !== "function") {
      throw new Error(t("request_failed"));
    }
    field.disabled = true;
    try {
      await window.Smf.savePreferences({ instance_labels: patch });
      var card = field.closest("[data-connection]");
      var heading = card && card.querySelector("h2");
      if (heading) {
        heading.textContent = value || (field.getAttribute("placeholder") || runtimeKey);
      }
      toast(t("instance_label_saved"));
    } finally {
      field.disabled = false;
    }
  }

  document.querySelectorAll("[data-instance-label]").forEach(function (input) {
    input.addEventListener("keydown", function (event) {
      if (event.key === "Enter") {
        event.preventDefault();
        saveLabel(input).catch(function (error) {
          toast(error.message || String(error));
        });
      }
    });
  });

  document.querySelectorAll("[data-instance-label-save]").forEach(function (button) {
    button.addEventListener("click", function () {
      var key = button.getAttribute("data-instance-label-save");
      var field = document.querySelector('[data-instance-label="' + key + '"]');
      saveLabel(field).catch(function (error) {
        toast(error.message || String(error));
      });
    });
  });
})();
