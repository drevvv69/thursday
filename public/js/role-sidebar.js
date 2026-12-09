(function () {
  "use strict";

  const root = document.documentElement;
  const sidebar = document.getElementById("roleSidebar");
  const mobileButton = document.getElementById("roleSidebarMobileToggle");
  const backdrop = document.querySelector("[data-sidebar-backdrop]");
  const media = window.matchMedia("(max-width: 1023px)");
  let mobileFocusReturn = null;

  if (!sidebar) return;

  function isMobile() {
    return media.matches;
  }

  function closeMobileSidebar(restoreFocus) {
    sidebar.classList.remove("is-open");
    root.classList.remove("role-sidebar-open");
    if (backdrop) backdrop.hidden = true;
    if (mobileButton) mobileButton.setAttribute("aria-expanded", "false");
    if (restoreFocus && mobileFocusReturn) mobileFocusReturn.focus();
    mobileFocusReturn = null;
  }

  function openMobileSidebar() {
    mobileFocusReturn = document.activeElement;
    sidebar.classList.add("is-open");
    root.classList.add("role-sidebar-open");
    if (backdrop) backdrop.hidden = false;
    if (mobileButton) mobileButton.setAttribute("aria-expanded", "true");
    const firstItem = getFocusableSidebarItems()[0];
    if (firstItem) firstItem.focus();
  }

  function getFocusableSidebarItems() {
    return Array.from(sidebar.querySelectorAll("a, button"))
      .filter(function (item) {
        return !item.disabled && item.getClientRects().length > 0;
      });
  }

  if (mobileButton) {
    mobileButton.addEventListener("click", function () {
      if (sidebar.classList.contains("is-open")) closeMobileSidebar(true);
      else openMobileSidebar();
    });
  }

  if (backdrop) {
    backdrop.addEventListener("click", function () {
      closeMobileSidebar(true);
    });
  }

  sidebar.addEventListener("click", function (event) {
    if (isMobile() && event.target.closest("a")) closeMobileSidebar(false);
  });

  document.addEventListener("keydown", function (event) {
    if (!sidebar.classList.contains("is-open")) return;
    if (event.key === "Escape") {
      closeMobileSidebar(true);
      if (mobileButton) mobileButton.focus();
      return;
    }
    if (event.key !== "Tab") return;

    const items = getFocusableSidebarItems();
    if (!items.length) return;
    const first = items[0];
    const last = items[items.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });

  function handleBreakpointChange() {
    if (!isMobile()) closeMobileSidebar(false);
  }

  if (media.addEventListener) media.addEventListener("change", handleBreakpointChange);
  else media.addListener(handleBreakpointChange);
})();
