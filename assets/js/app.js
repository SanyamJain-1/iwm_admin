(function () {
  const STORAGE_KEY = "iwm_theme";
  const mediaQuery = window.matchMedia
    ? window.matchMedia("(prefers-color-scheme: dark)")
    : null;

  function getStoredTheme() {
    try {
      const val = localStorage.getItem(STORAGE_KEY);
      return val === "light" || val === "dark" ? val : null;
    } catch (e) {
      return null;
    }
  }

  function setStoredTheme(theme) {
    try {
      localStorage.setItem(STORAGE_KEY, theme);
    } catch (e) {
      // Ignore storage errors
    }
  }

  function getSystemTheme() {
    return mediaQuery && mediaQuery.matches ? "dark" : "light";
  }

  function syncToggleButton(activeTheme) {
    const btn = document.getElementById("themeToggleBtn");
    if (!btn) return;
    const isDark = activeTheme === "dark";
    btn.textContent = isDark ? "Light Mode" : "Dark Mode";
    btn.setAttribute("aria-pressed", String(isDark));
  }

  function applyTheme(theme) {
    const normalized = theme === "dark" ? "dark" : "light";
    document.documentElement.setAttribute("data-theme", normalized);
    document.documentElement.setAttribute("data-bs-theme", normalized);
    document.documentElement.style.colorScheme = normalized;
    syncToggleButton(normalized);
  }

  function toggleTheme() {
    const current =
      document.documentElement.getAttribute("data-theme") === "dark"
        ? "dark"
        : "light";
    const next = current === "dark" ? "light" : "dark";
    setStoredTheme(next);
    applyTheme(next);
  }

  applyTheme(getStoredTheme() || getSystemTheme());

  function bindDirectButton() {
    const btn = document.getElementById("themeToggleBtn");
    if (btn && !btn.dataset.themeBound) {
      btn.dataset.themeBound = "1";
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        toggleTheme();
      });
    }
    syncToggleButton(
      document.documentElement.getAttribute("data-theme") || "light",
    );
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bindDirectButton);
  } else {
    bindDirectButton();
  }

  document.addEventListener("click", function (event) {
    if (event.target.closest("#themeToggleBtn")) {
      event.preventDefault();
      toggleTheme();
    }
  });

  if (mediaQuery) {
    const onSystemChange = function (e) {
      if (!getStoredTheme()) {
        applyTheme(e.matches ? "dark" : "light");
      }
    };
    if (typeof mediaQuery.addEventListener === "function") {
      mediaQuery.addEventListener("change", onSystemChange);
    } else if (typeof mediaQuery.addListener === "function") {
      mediaQuery.addListener(onSystemChange);
    }
  }
})();
