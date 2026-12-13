(() => {
  const settingsKey = "eat2go-settings";
  let settings = {};

  try {
    const savedSettings = JSON.parse(localStorage.getItem(settingsKey) || "{}");
    if (savedSettings && typeof savedSettings === "object" && !Array.isArray(savedSettings)) {
      settings = savedSettings;
    }
  } catch {
    localStorage.removeItem(settingsKey);
  }

  function syncTheme() {
    const isDark = settings.theme === "dark";
    document.documentElement.classList.toggle("eat2go-dark-mode", isDark);
    const toggle = document.querySelector("[data-dashboard-theme-toggle]");
    if (!toggle) return;

    const label = isDark ? "Switch to light mode" : "Switch to dark mode";
    toggle.setAttribute("aria-label", label);
    toggle.setAttribute("title", label);
    toggle.setAttribute("aria-pressed", String(isDark));
    toggle.innerHTML = `<i class="bi ${isDark ? "bi-sun-fill" : "bi-moon-stars-fill"}" aria-hidden="true"></i>`;
  }

  document.addEventListener("DOMContentLoaded", () => {
    const toggle = document.querySelector("[data-dashboard-theme-toggle]");
    if (!toggle) return;
    syncTheme();
    toggle.addEventListener("click", () => {
      settings = {
        ...settings,
        theme: settings.theme === "dark" ? "light" : "dark",
      };
      localStorage.setItem(settingsKey, JSON.stringify(settings));
      syncTheme();
    });
  });

  window.addEventListener("storage", event => {
    if (event.key !== settingsKey) return;
    if (!event.newValue) {
      settings = {};
    } else {
      try {
        const savedSettings = JSON.parse(event.newValue);
        settings = savedSettings && typeof savedSettings === "object" && !Array.isArray(savedSettings)
          ? savedSettings
          : {};
      } catch {
        settings = {};
      }
    }
    syncTheme();
  });

  syncTheme();
})();
