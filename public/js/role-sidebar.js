(function () {
  "use strict";

  const root = document.documentElement;
  const sidebar = document.getElementById("roleSidebar");
  const collapseButton = document.getElementById("roleSidebarCollapse");
  const mobileButton = document.getElementById("roleSidebarMobileToggle");
  const backdrop = document.querySelector("[data-sidebar-backdrop]");
  const preferenceKey = "victoria.sidebar.collapsed";
  const media = window.matchMedia("(max-width: 1023px)");
  let mobileFocusReturn = null;
  let resizeTimer = null;

  if (!sidebar) return;

  const sidebarLinks = Array.from(sidebar.querySelectorAll("[data-sidebar-tooltip]"));

  function isMobile() {
    return media.matches;
  }

  function updateCollapseButton() {
    if (!collapseButton) return;
    const expanded = !root.classList.contains("sidebar-collapsed");
    collapseButton.setAttribute("aria-expanded", String(expanded));
    collapseButton.setAttribute("aria-label", expanded ? "Collapse sidebar" : "Expand sidebar");
  }

  function updateTooltips() {
    const enable = !isMobile() && root.classList.contains("sidebar-collapsed");
    const bootstrapAvailable = Boolean(window.bootstrap && window.bootstrap.Tooltip);
    root.classList.toggle("sidebar-tooltip-fallback", enable && !bootstrapAvailable);
    sidebarLinks.forEach(function (link) {
      const label = link.getAttribute("data-sidebar-tooltip");
      const existing = bootstrapAvailable
        ? window.bootstrap.Tooltip.getInstance(link)
        : null;

      if (enable) {
        link.setAttribute("title", label);
        if (bootstrapAvailable && !existing) {
          new window.bootstrap.Tooltip(link, {
            container: "body",
            placement: "right",
            trigger: "hover focus"
          });
        }
      } else {
        if (existing) existing.dispose();
        link.removeAttribute("title");
        link.removeAttribute("data-bs-original-title");
      }
    });
  }

  function notifyLayoutChanged() {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(function () {
      window.dispatchEvent(new Event("resize"));
    }, 270);
  }

  function setCollapsed(collapsed) {
    if (isMobile()) return;
    root.classList.toggle("sidebar-collapsed", collapsed);
    updateCollapseButton();
    updateTooltips();
    try {
      window.localStorage.setItem(preferenceKey, String(collapsed));
    } catch (error) {
      console.warn("Sidebar preference could not be saved.", error);
    }
    notifyLayoutChanged();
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

  if (collapseButton) {
    collapseButton.addEventListener("click", function () {
      setCollapsed(!root.classList.contains("sidebar-collapsed"));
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
    updateCollapseButton();
    updateTooltips();
  }

  if (media.addEventListener) media.addEventListener("change", handleBreakpointChange);
  else media.addListener(handleBreakpointChange);

  updateCollapseButton();
  updateTooltips();
})();
