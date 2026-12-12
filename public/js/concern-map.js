(function () {
  const mapElement = document.getElementById("locationMap");
  const currentLocationButton = document.getElementById("useCurrentLocation");
  const message = document.getElementById("locationMessage");
  const latitudeInput = document.getElementById("latitude");
  const longitudeInput = document.getElementById("longitude");
  const locationInput = document.getElementById("location");
  const barangaySelect = document.getElementById("barangay");

  if (!mapElement || !currentLocationButton || !message || !latitudeInput ||
      !longitudeInput || !locationInput || !barangaySelect) return;

  const victoriaCenter = [13.177, 121.278];
  const initialMapMessage = "Select a barangay to center the map and set a starting pin, then click or drag the pin to the exact location inside Victoria.";
  let map;
  let marker;
  let mapInitialization;
  let leafletLoading;
  let barangayChangedByUser = Boolean(barangaySelect.value);
  let lastAutoLocation = "";
  let barangayCoordinates = {};
  let victoriaBoundary = [];
  let lastValidPoint = null;

  function setMessage(text, isError) {
    message.textContent = text;
    message.classList.toggle("location-error", Boolean(isError));
    message.setAttribute("role", isError ? "alert" : "status");
    message.setAttribute("aria-live", isError ? "assertive" : "polite");
  }

  try {
    victoriaBoundary = JSON.parse(mapElement.dataset.victoriaBoundary || "[]");
    if (!Array.isArray(victoriaBoundary) || victoriaBoundary.length < 3) {
      throw new Error("Victoria boundary is missing");
    }
  } catch (error) {
    setMessage("Victoria's municipal boundary could not be loaded. Map pin selection is unavailable.", true);
    currentLocationButton.disabled = true;
    return;
  }

  try {
    barangayCoordinates = JSON.parse(mapElement.dataset.barangayCoordinates || "{}");
  } catch (error) {
    setMessage("Barangay locations could not be loaded. You can still place a pin inside Victoria and select the barangay.");
  }

  function getBarangayPoint(name) {
    const point = barangayCoordinates[name];
    if (!Array.isArray(point) || point.length < 2) return null;

    const latitude = Number(point[0]);
    const longitude = Number(point[1]);
    return Number.isFinite(latitude) && Number.isFinite(longitude) &&
      isInsideVictoria(latitude, longitude) ? [latitude, longitude] : null;
  }

  function selectedBarangayName() {
    return barangaySelect.selectedOptions[0]?.dataset.name || barangaySelect.value;
  }

  function moveToSelectedBarangay() {
    const name = selectedBarangayName();
    if (!name) return;

    const point = getBarangayPoint(name);
    if (!point) {
      setMessage("The selected barangay's map location is unavailable. You can still place a pin inside Victoria.");
      return;
    }

    initializeMap().then(function (initialized) {
      if (!initialized || selectedBarangayName() !== name) return;

      map.setView(point, 16);
      if (updatePin(point[0], point[1])) {
        setMessage("Map centered on " + name + ". Drag the pin or click inside Victoria to pinpoint the exact location.");
      }
    });
  }

  barangaySelect.addEventListener("change", function () {
    barangayChangedByUser = true;
    moveToSelectedBarangay();
  });

  function isOnSegment(lat, lng, latA, lngA, latB, lngB) {
    const epsilon = 1e-10;
    const crossProduct = (lng - lngA) * (latB - latA) -
      (lat - latA) * (lngB - lngA);

    return Math.abs(crossProduct) <= epsilon &&
      lng >= Math.min(lngA, lngB) - epsilon &&
      lng <= Math.max(lngA, lngB) + epsilon &&
      lat >= Math.min(latA, latB) - epsilon &&
      lat <= Math.max(latA, latB) + epsilon;
  }

  function isInsideVictoria(lat, lng) {
    let inside = false;
    let previous = victoriaBoundary.length - 1;

    for (let index = 0; index < victoriaBoundary.length; index++) {
      const point = victoriaBoundary[index];
      const previousPoint = victoriaBoundary[previous];
      if (!Array.isArray(point) || point.length < 2 ||
          !Array.isArray(previousPoint) || previousPoint.length < 2) return false;

      const pointLat = Number(point[0]);
      const pointLng = Number(point[1]);
      const previousLat = Number(previousPoint[0]);
      const previousLng = Number(previousPoint[1]);

      if (isOnSegment(lat, lng, pointLat, pointLng, previousLat, previousLng)) return true;

      if (((pointLat > lat) !== (previousLat > lat)) &&
          lng < (previousLng - pointLng) * (lat - pointLat) /
            (previousLat - pointLat) + pointLng) {
        inside = !inside;
      }

      previous = index;
    }

    return inside;
  }

  function closestBarangay(lat, lng) {
    let closest = null;

    Object.entries(barangayCoordinates).forEach(function (entry) {
      const name = entry[0];
      const point = entry[1];
      if (!Array.isArray(point) || point.length < 2) return;

      const toRadians = function (degrees) {
        return degrees * Math.PI / 180;
      };
      const barangayLat = Number(point[0]);
      const dLat = toRadians(barangayLat - lat);
      const dLng = toRadians(Number(point[1]) - lng);
      const a = Math.sin(dLat / 2) ** 2 +
        Math.cos(toRadians(lat)) * Math.cos(toRadians(barangayLat)) *
        Math.sin(dLng / 2) ** 2;
      const distance = 6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));

      if (!closest || distance < closest.distance) {
        closest = { name: name, distance: distance };
      }
    });

    return closest && closest.distance <= 8000 ? closest : null;
  }

  function updatePin(lat, lng) {
    if (!isInsideVictoria(lat, lng)) {
      if (marker && lastValidPoint) marker.setLatLng(lastValidPoint);
      setMessage("The pin must be inside Victoria. Choose a location within the outlined boundary.", true);
      return false;
    }

    if (!marker) {
      marker = L.marker([lat, lng], { draggable: true }).addTo(map);
      marker.on("dragend", function () {
        const point = marker.getLatLng();
        updatePin(point.lat, point.lng);
      });
    } else {
      marker.setLatLng([lat, lng]);
    }

    lastValidPoint = [lat, lng];
    const latText = lat.toFixed(4);
    const lngText = lng.toFixed(4);
    latitudeInput.value = latText;
    longitudeInput.value = lngText;

    const nearest = closestBarangay(lat, lng);
    if (!barangayChangedByUser && nearest &&
        Array.from(barangaySelect.options).some(function (option) {
          return (option.dataset.name || option.value) === nearest.name;
        })) {
      const option = Array.from(barangaySelect.options)
        .find(function (item) { return (item.dataset.name || item.value) === nearest.name; });
      barangaySelect.value = option.value;
    }

    const autoLocation = (nearest ? "Near " + nearest.name + " " : "") +
      "(map pin: " + latText + ", " + lngText + ")";
    if (!locationInput.value.trim() || locationInput.value === lastAutoLocation) {
      locationInput.value = autoLocation;
      lastAutoLocation = autoLocation;
    }

    setMessage(nearest
      ? "Pin saved. Closest barangay estimate: " + nearest.name + ". Please verify the selection."
      : "Pin saved. Please select the correct barangay and add a nearby landmark.");
    return true;
  }

  function loadLeaflet() {
    if (window.L) return Promise.resolve();
    if (leafletLoading) return leafletLoading;

    leafletLoading = new Promise(function (resolve, reject) {
      const script = document.createElement("script");
      const timeout = window.setTimeout(function () {
        script.remove();
        reject(new Error("Leaflet loading timed out"));
      }, 12000);

      script.src = "https://unpkg.com/leaflet@1.9.4/dist/leaflet.js";
      script.integrity = "sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=";
      script.crossOrigin = "";
      script.onload = function () {
        window.clearTimeout(timeout);
        if (window.L) resolve();
        else reject(new Error("Leaflet did not initialize"));
      };
      script.onerror = function () {
        window.clearTimeout(timeout);
        reject(new Error("Leaflet could not be loaded"));
      };
      document.head.appendChild(script);
    }).catch(function (error) {
      leafletLoading = null;
      throw error;
    });

    return leafletLoading;
  }

  function initializeMap() {
    if (map) return Promise.resolve(true);
    if (mapInitialization) return mapInitialization;

    setMessage("Loading map...");
    mapInitialization = loadLeaflet().then(function () {
      const savedLat = Number(latitudeInput.value);
      const savedLng = Number(longitudeInput.value);
      const hasCoordinates = latitudeInput.value !== "" || longitudeInput.value !== "";
      const hasSavedPoint = Number.isFinite(savedLat) && Number.isFinite(savedLng) &&
        latitudeInput.value !== "" && longitudeInput.value !== "";
      const savedPointIsInside = hasSavedPoint && isInsideVictoria(savedLat, savedLng);

      if (hasCoordinates && !savedPointIsInside) {
        latitudeInput.value = "";
        longitudeInput.value = "";
      }

      const boundaryBounds = L.latLngBounds(victoriaBoundary);

      map = L.map(mapElement, {
        zoomControl: true,
        scrollWheelZoom: true,
        doubleClickZoom: true,
        touchZoom: true,
        keyboard: true,
        minZoom: 11,
        maxZoom: 19,
        maxBounds: boundaryBounds,
        maxBoundsViscosity: 1
      }).setView(savedPointIsInside ? [savedLat, savedLng] : victoriaCenter, savedPointIsInside ? 16 : 13);

      L.polygon(victoriaBoundary, {
        color: "#166534",
        weight: 2,
        fillColor: "#22c55e",
        fillOpacity: 0.06,
        interactive: false
      }).addTo(map);

      const tiles = L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: "&copy; OpenStreetMap contributors"
      }).addTo(map);

      tiles.on("tileerror", function () {
        setMessage("Map tiles could not load. Check your connection; pin selection is still available.");
      });

      map.on("click", function (event) {
        updatePin(event.latlng.lat, event.latlng.lng);
      });

      if (savedPointIsInside) {
        updatePin(savedLat, savedLng);
      } else {
        marker = L.marker(victoriaCenter, { draggable: true }).addTo(map);
        lastValidPoint = victoriaCenter;
        marker.on("dragend", function () {
          const point = marker.getLatLng();
          updatePin(point.lat, point.lng);
        });
        if (hasCoordinates) {
          setMessage("The saved pin was outside Victoria and has been cleared. Choose a location within the outlined boundary.", true);
        }
      }

      return new Promise(function (resolve) {
        window.requestAnimationFrame(function () {
          map.invalidateSize();
          resolve(true);
        });
      });
    }).catch(function () {
      setMessage("The map could not load. Check your connection and retry.", true);
      return false;
    }).then(function (initialized) {
      if (initialized && message.textContent === "Loading map...") {
        setMessage(initialMapMessage);
      }
      mapInitialization = null;
      return initialized;
    });

    return mapInitialization;
  }

  function useCurrentLocation() {
    if (!navigator.geolocation) {
      setMessage("GPS is unavailable. Click the map to place a pin or select your barangay.", true);
      return;
    }

    setMessage("Requesting your current location...");
    try {
      navigator.geolocation.getCurrentPosition(function (position) {
        const lat = position.coords.latitude;
        const lng = position.coords.longitude;
        if (!isInsideVictoria(lat, lng)) {
          setMessage("You are not currently in Victoria. Choose a location within the outlined boundary.", true);
          return;
        }
        map.setView([lat, lng], 16);
        updatePin(lat, lng);
      }, function (error) {
        const messages = {
          1: "We couldn't access your location, so we can't confirm whether you are in Victoria. Allow location access or select a location on the map.",
          2: "Your location could not be determined. Click the map to place a pin or select your barangay.",
          3: "Location lookup timed out. Click the map to place a pin or select your barangay."
        };
        setMessage(messages[error.code] || "GPS is unavailable. Click the map to place a pin or select your barangay.", true);
      }, {
        enableHighAccuracy: true,
        timeout: 15000,
        maximumAge: 60000
      });
    } catch (error) {
      setMessage("GPS could not be started. Click the map to place a pin or select your barangay.", true);
    }
  }

  currentLocationButton.addEventListener("click", async function () {
    if (await initializeMap()) useCurrentLocation();
  });

  initializeMap();
})();