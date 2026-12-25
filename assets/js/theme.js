(function () {
  var STORAGE_KEY = "iwm_theme";
  var mediaQuery = window.matchMedia
    ? window.matchMedia("(prefers-color-scheme: dark)")
    : null;

  function getSystemTheme() {
    return mediaQuery && mediaQuery.matches ? "dark" : "light";
  }

  function readSavedTheme() {
    try {
      var val = localStorage.getItem(STORAGE_KEY);
      return val === "light" || val === "dark" ? val : null;
    } catch (e) {
      return null;
    }
  }

  function writeSavedTheme(mode) {
    try {
      if (mode === "light" || mode === "dark") {
        localStorage.setItem(STORAGE_KEY, mode);
      } else {
        localStorage.removeItem(STORAGE_KEY);
      }
    } catch (e) {}
  }

  function syncUi(activeTheme, isManualOverride) {
    var toggleBtn = document.getElementById("themeToggleBtn");
    var autoBtn = document.getElementById("themeAutoBtn");

    if (toggleBtn) {
      toggleBtn.textContent =
        activeTheme === "dark" ? "Light Mode" : "Dark Mode";
      toggleBtn.setAttribute(
        "aria-pressed",
        activeTheme === "dark" ? "true" : "false",
      );
    }

    if (autoBtn) {
      autoBtn.classList.toggle("d-none", !isManualOverride);
    }
  }

  function applyTheme(mode, persistManual) {
    var theme = mode === "dark" ? "dark" : "light";
    document.documentElement.setAttribute("data-theme", theme);
    document.documentElement.setAttribute("data-bs-theme", theme);
    document.documentElement.style.colorScheme = theme;

    if (persistManual) {
      writeSavedTheme(theme);
    }

    var saved = readSavedTheme();
    syncUi(theme, saved !== null);

    window.dispatchEvent(
      new CustomEvent("iwm:themechange", {
        detail: { theme: theme, source: saved !== null ? "manual" : "system" },
      }),
    );
  }

  function init() {
    var saved = readSavedTheme();
    var initial = saved !== null ? saved : getSystemTheme();
    applyTheme(initial, false);

    var toggleBtn = document.getElementById("themeToggleBtn");
    if (toggleBtn) {
      toggleBtn.addEventListener("click", function () {
        var current =
          document.documentElement.getAttribute("data-theme") === "dark"
            ? "dark"
            : "light";
        applyTheme(current === "dark" ? "light" : "dark", true);
      });
    }

    var autoBtn = document.getElementById("themeAutoBtn");
    if (autoBtn) {
      autoBtn.addEventListener("click", function () {
        writeSavedTheme(null);
        applyTheme(getSystemTheme(), false);
      });
    }

    if (mediaQuery) {
      var onChange = function (event) {
        if (readSavedTheme() === null) {
          applyTheme(event.matches ? "dark" : "light", false);
        }
      };

      if (typeof mediaQuery.addEventListener === "function") {
        mediaQuery.addEventListener("change", onChange);
      } else if (typeof mediaQuery.addListener === "function") {
        mediaQuery.addListener(onChange);
      }
    }

    window.addEventListener("storage", function (event) {
      if (event.key === STORAGE_KEY) {
        var next =
          event.newValue === "light" || event.newValue === "dark"
            ? event.newValue
            : getSystemTheme();
        applyTheme(next, false);
      }
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
