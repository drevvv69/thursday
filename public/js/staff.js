/* staff.js: tiny helpers for the SB member pages (menu, pop-ups, tabs, clickable rows). */
(function () {
  "use strict";
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // Phone menu: the button shows or hides the sidebar
  var menuBtn = $("#menuBtn"), sidebar = $("#sidebar");
  if (menuBtn && sidebar) {
    var previousMenuFocus=null;
    var closeMenu=function(){sidebar.classList.remove("open");menuBtn.setAttribute("aria-expanded","false");if(previousMenuFocus)previousMenuFocus.focus();};
    menuBtn.addEventListener("click", function (e) {
      e.stopPropagation();
      if(sidebar.classList.contains("open")){closeMenu();return;}
      previousMenuFocus=document.activeElement;
      sidebar.classList.add("open");
      menuBtn.setAttribute("aria-expanded","true");
      var first=$("a,button",sidebar);if(first)first.focus();
    });
    document.addEventListener("click", function (e) { if (!e.target.closest("#sidebar")&&!e.target.closest("#menuBtn")) closeMenu(); });
    document.addEventListener("keydown",function(e){
      if(e.key==="Escape"&&sidebar.classList.contains("open"))closeMenu();
      if(e.key==="Tab"&&sidebar.classList.contains("open")){
        var items=$$("a,button,input",sidebar).filter(function(el){return !el.disabled;});
        if(!items.length)return;
        var first=items[0],last=items[items.length-1];
        if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}
        else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}
      }
    });
  }

  // Pop-ups: a button with data-open="id" opens the .modal-back with that id; data-close or Esc closes it
  $$("[data-open]").forEach(function (b) {
    b.addEventListener("click", function () {
      var m = document.getElementById(b.dataset.open);
      if (!m) return;
      m.classList.add("open");
      var f = $("input:not([type=hidden]),select,textarea", m);
      if (f) f.focus();
    });
  });
  $$(".modal-back").forEach(function (m) {
    m.addEventListener("click", function (e) { if (e.target === m || e.target.closest("[data-close]")) m.classList.remove("open"); });
  });
  $$("[data-file-picker]").forEach(function (picker) {
    var input = $("[data-file-input]", picker);
    var clear = $("[data-file-clear]", picker);
    var status = $("[data-file-status]", picker);
    if (!input || !clear) return;

    input.addEventListener("change", function () {
      var file = input.files && input.files[0];
      clear.hidden = !file;
      if (file) {
        var errorId = input.getAttribute("aria-describedby");
        var error = errorId ? document.getElementById(errorId) : null;
        input.classList.remove("invalid");
        input.removeAttribute("aria-invalid");
        input.removeAttribute("aria-describedby");
        if (error) error.hidden = true;
        if (status) status.textContent = "Selected: " + file.name;
      }
    });

    clear.addEventListener("click", function () {
      input.value = "";
      clear.hidden = true;
      if (status) status.textContent = "";
      input.focus();
    });
  });
  $$("[data-keyword-manager]").forEach(function (manager) {
    var rows = $("[data-keyword-rows]", manager);
    var template = $("[data-keyword-template]", manager);
    var addButton = $("[data-add-keyword]", manager);
    var emptyState = $("[data-empty-keywords]", manager);
    if (!rows || !template || !addButton) return;

    var nextIndex = 0;
    rows.querySelectorAll("[name^='keywords[']").forEach(function (input) {
      var match = input.name.match(/^keywords\[(\d+)\]/);
      if (match) nextIndex = Math.max(nextIndex, Number(match[1]) + 1);
    });

    addButton.addEventListener("click", function () {
      var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
      rows.insertAdjacentHTML("beforeend", html);
      if (emptyState) emptyState.hidden = true;
      var addedRow = rows.lastElementChild;
      var firstInput = addedRow && $("input", addedRow);
      if (firstInput) firstInput.focus();
    });

    manager.addEventListener("click", function (event) {
      var removeButton = event.target.closest("[data-remove-keyword]");
      if (!removeButton) return;
      var row = removeButton.closest("[data-keyword-row]");
      if (row) row.remove();
      if (emptyState) emptyState.hidden = rows.querySelector("[data-keyword-row]") !== null;
    });
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") $$(".modal-back.open").forEach(function (m) { m.classList.remove("open"); });
  });

  // Tabs: buttons with data-tab show the panel with the same data-panel. The wrapper's data-initial picks the first tab.
  $$("[data-tabs]").forEach(function (root) {
    var btns = $$("[data-tab]", root), panels = $$("[data-panel]", root);
    function show(n) {
      btns.forEach(function (b) {
        var active = b.dataset.tab === n;
        b.classList.toggle("active", active);
        b.setAttribute("aria-selected", active ? "true" : "false");
        b.tabIndex = active ? 0 : -1;
      });
      panels.forEach(function (p) { p.hidden = p.dataset.panel !== n; });
    }
    btns.forEach(function (b) { b.addEventListener("click", function () { show(b.dataset.tab); }); });
    show(root.dataset.initial || (btns[0] && btns[0].dataset.tab));
  });

  // Fetches the dashboard marker data and builds an interactive Leaflet map.
  window.initOverviewMap = async function (url, elId) {
    elId = elId || "overview-map";
    var el = document.getElementById(elId);
    if (!el) return;
    var status = document.getElementById("mapStatus");
    var retry = document.getElementById("mapRetry");
    var setStatus = function (message, showRetry) {
      if (status) status.textContent = message;
      if (retry) retry.hidden = !showRetry;
    };

    if (!window.L) {
      setStatus("The map library could not load. Check your connection and retry.", true);
      return;
    }

    var map = L.map(el, {
      zoomControl: true,
      scrollWheelZoom: true,
      doubleClickZoom: true,
      dragging: true,
      touchZoom: true,
      keyboard: true
    }).setView([13.177, 121.278], 11);
    L.control.scale({ imperial: false }).addTo(map);
    var tileLayer = L.tileLayer("https://tile.openstreetmap.de/{z}/{x}/{y}.png", {
      maxZoom: 19,
      attribution: "&copy; OpenStreetMap contributors"
    }).addTo(map);
    setStatus("Loading map markers...", false);
    tileLayer.on("tileerror", function () {
      setStatus("Map markers are available, but basemap tiles could not load. Check your connection and retry.", true);
    });

    var bounds = [];
    var recurringMarkers = [];
    var heatLayer = null;
    var heatAvailable = false;
    var mapStatusBase = "";
    var reportCount = 0;
    var heatToggle = document.getElementById("toggle-heatmap");
    var recurringToggle = document.getElementById("toggleRecurring");
    var updateLayerStatus = function () {
      if (!mapStatusBase) return;
      var message = mapStatusBase;
      if (heatAvailable) {
        message += " Heatmap is " + (heatToggle && heatToggle.checked ? "on." : "off.");
      } else if (reportCount > 0) {
        message += " Heatmap layer could not load.";
      }
      setStatus(message, !heatAvailable && reportCount > 0);
    };
    var syncLayerToggles = function () {
      if (heatLayer && heatToggle) {
        if (heatToggle.checked && !map.hasLayer(heatLayer)) map.addLayer(heatLayer);
        if (!heatToggle.checked && map.hasLayer(heatLayer)) map.removeLayer(heatLayer);
      }
      recurringMarkers.forEach(function (marker) {
        if (recurringToggle && recurringToggle.checked && !map.hasLayer(marker)) map.addLayer(marker);
        if (recurringToggle && !recurringToggle.checked && map.hasLayer(marker)) map.removeLayer(marker);
      });
    };
    document.querySelectorAll(".map-toggles input[type='checkbox']").forEach(function (toggle) {
      toggle.addEventListener("change", function () {
        syncLayerToggles();
        updateLayerStatus();
      });
    });
    var escapeHtml = function (value) {
      return String(value == null ? "" : value).replace(/[&<>"']/g, function (char) {
        return { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;" }[char];
      });
    };
    var pin = function (item, color, title, detail, link, usePinIcon) {
      var lat = Number(item.latitude);
      var lng = Number(item.longitude);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

      var marker = usePinIcon
        ? L.marker([lat, lng]).addTo(map)
        : L.circleMarker([lat, lng], {
            radius: 8,
            color: "#ffffff",
            weight: 2,
            fillColor: color,
            fillOpacity: 0.92
          }).addTo(map);

      var popup = "<strong>" + escapeHtml(title) + "</strong>";
      if (detail) popup += "<br>" + escapeHtml(detail);
      if (link) popup += '<br><a href="' + escapeHtml(link) + '">View concern</a>';
      marker.bindPopup(popup);
      marker.on("keypress", function (event) {
        if (event.originalEvent && (event.originalEvent.key === "Enter" || event.originalEvent.key === " ")) marker.openPopup();
      });
      bounds.push([lat, lng]);
    };
    var recurringPin = function (report) {
      var lat = Number(report.latitude);
      var lng = Number(report.longitude);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

      var marker = L.circleMarker([lat, lng], {
        radius: 11,
        color: "#991b1b",
        fillColor: "#ef4444",
        fillOpacity: 0.96,
        weight: 3,
        className: "recurring-issue-marker"
      });
      if (!recurringToggle || recurringToggle.checked) marker.addTo(map);

      var popup = '<div class="recurring-popup"><span class="recurring-popup-badge">RECURRING ISSUE</span>';
      popup += "<strong>" + escapeHtml(report.title || "Concern") + "</strong>";
      if (report.detail) popup += "<p>" + escapeHtml(report.detail) + "</p>";
      popup += "<p><b>" + escapeHtml(report.recurring_total || report.reports_count || 1) + " reports</b>";
      popup += "<br>Recurring across <b>" + escapeHtml(report.recurring_span || 0) + " months</b></p>";
      if (report.url) popup += '<a href="' + escapeHtml(report.url) + '">View concern</a>';
      if (report.recurring_url) popup += '<br><a href="' + escapeHtml(report.recurring_url) + '">Analyze recurring issue</a>';
      popup += "</div>";
      marker.bindPopup(popup);
      marker.on("keypress", function (event) {
        if (event.originalEvent && (event.originalEvent.key === "Enter" || event.originalEvent.key === " ")) marker.openPopup();
      });
      recurringMarkers.push(marker);
      bounds.push([lat, lng]);
    };

    try {
      var response = await fetch(url, { headers: { Accept: "application/json" } });
      if (!response.ok) throw new Error("Map data unavailable");
      var data = await response.json();
      map.invalidateSize();
      var reports = data.reports || [];
      reportCount = reports.length;
      var heatPoints = reports.map(function (report) {
        return [Number(report.latitude), Number(report.longitude), Number(report.heat_intensity)];
      }).filter(function (point) {
        return Number.isFinite(point[0]) && Number.isFinite(point[1]) && Number.isFinite(point[2]);
      });

      if (typeof L.heatLayer === "function") {
        heatLayer = L.heatLayer(heatPoints, {
          radius: 28,
          blur: 18,
          maxZoom: 15,
          max: 1,
          minOpacity: 0.2,
          gradient: { 0.3: "#3b82f6", 0.6: "#f59e0b", 1.0: "#dc2626" }
        });
        heatAvailable = true;
        if (!heatToggle || heatToggle.checked) heatLayer.addTo(map);
      } else if (heatToggle) {
        heatToggle.disabled = true;
      }

      reports.forEach(function (report) {
        var countText = report.reports_count > 1 ? report.reports_count + " reports" : "1 report";
        if (report.is_recurring === true) {
          recurringPin(report);
        } else {
          pin(report, "#e0a02e", report.title || "Concern", (report.detail || "") + " • " + countText, report.url, true);
        }
      });
      (data.cleanups || []).forEach(function (cleanup) {
        pin(cleanup, "#1f7a3d", cleanup.title || "Cleanup", cleanup.detail || "", cleanup.url || null);
      });

      syncLayerToggles();

      if (bounds.length) {
        map.fitBounds(bounds, { padding: [25, 25], maxZoom: 15 });
        mapStatusBase = "Map loaded with " + reports.length + " citizen-submitted concern marker(s).";
      } else {
        map.setView([13.177, 121.278], 11);
        el.setAttribute("aria-label", "Interactive map of concern locations. No markers match the selected filters.");
        mapStatusBase = "No citizen-submitted concerns with saved coordinates match these filters.";
      }
      updateLayerStatus();
      setTimeout(function () { map.invalidateSize(); }, 100);
    } catch (error) {
      setStatus("Map data could not be loaded. Check your connection and retry.", true);
    }
  };

  var mapRetry = document.getElementById("mapRetry");
  if (mapRetry) {
    mapRetry.addEventListener("click", function () {
      window.location.reload();
    });
  }
})();
