// EAT2Go landing and store navigation.
(() => {
  document.addEventListener("DOMContentLoaded", () => {
    const splash = document.getElementById("splash-screen");
    const welcomeScreen = document.getElementById("welcome-screen");
    const customerApp = document.getElementById("customer-app");
    const storeDashboard = document.getElementById("store-dashboard");
    const params = new URLSearchParams(window.location.search);
    const welcomeSeenKey = "eat2go-welcome-seen";
    const launchStore = params.get("launch") === "1"
      || sessionStorage.getItem(welcomeSeenKey) === "1";
    const requestedPage = window.location.hash.slice(1);
    let openingStore = false;

    function openStore(scrollBehavior = "smooth") {
      if (openingStore) return;
      openingStore = true;
      sessionStorage.setItem(welcomeSeenKey, "1");

      const animateTransition = welcomeScreen
        && !welcomeScreen.hidden
        && !document.body.classList.contains("eat2go-reduced-motion");
      const revealStore = () => {
        if (welcomeScreen) welcomeScreen.hidden = true;
        if (customerApp) {
          customerApp.hidden = false;
          if (animateTransition) {
            customerApp.classList.add("app-entering");
            window.requestAnimationFrame(() => {
              window.requestAnimationFrame(() => customerApp.classList.remove("app-entering"));
            });
          }
        }
        window.history.replaceState(null, "", `${window.location.pathname}#store-dashboard`);
        window.requestAnimationFrame(() => {
          storeDashboard?.scrollIntoView({ behavior: scrollBehavior, block: "start" });
          window.dispatchEvent(new CustomEvent("eat2go:store-open"));
        });
      };

      if (animateTransition) {
        welcomeScreen.classList.add("is-leaving");
        document.querySelector(".welcome-art-wrap")?.classList.add("is-riding-away");
        window.setTimeout(revealStore, 650);
      } else {
        revealStore();
      }
    }

    window.setTimeout(() => {
      if (splash) {
        splash.classList.add("is-hidden");
        window.setTimeout(() => splash.remove(), 550);
      }
      document.body.classList.remove("is-loading");

      if (launchStore) {
        openStore("smooth");
        if (requestedPage && requestedPage !== "store-dashboard") {
          window.dispatchEvent(new CustomEvent("eat2go:open-page", { detail: requestedPage }));
        }
      } else {
        sessionStorage.setItem(welcomeSeenKey, "1");
        if (welcomeScreen) welcomeScreen.hidden = false;
        if (customerApp) customerApp.hidden = true;
      }
    }, 2450);

    document.getElementById("get-started")?.addEventListener("click", () => openStore());
    document.querySelectorAll("[data-open-store]").forEach((link) => {
      link.addEventListener("click", (event) => {
        event.preventDefault();
        openStore();
      });
    });
  });
})();
