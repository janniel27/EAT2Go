(async () => {
  const widget = document.querySelector("[data-store-pin-picker]");
  if (!widget) return;

  const canvas = widget.querySelector("[data-store-pin-map]");
  const latitudeInput = widget.querySelector("[data-store-pin-latitude]");
  const longitudeInput = widget.querySelector("[data-store-pin-longitude]");
  const clearButton = widget.querySelector("[data-store-pin-clear]");
  const status = widget.querySelector("[data-store-pin-status]");
  if (!canvas || !latitudeInput || !longitudeInput || !clearButton || !status) return;

  if (!window.L) {
    status.textContent = "The map library did not load. Check your internet connection and reload this page.";
    return;
  }

  if (!window.Eat2GoLiangaArea) {
    status.textContent = "Lianga boundary validation is unavailable. Refresh this page and try again.";
    return;
  }

  let boundary;
  try {
    boundary = await window.Eat2GoLiangaArea.ready;
  } catch (error) {
    status.textContent = error instanceof Error
      ? `Lianga map boundary could not load: ${error.message}`
      : "Lianga map boundary could not load. Check your connection and refresh.";
    return;
  }

  const liangaCenter = [8.6330237, 126.0934758];
  const savedLatitude = Number(widget.dataset.latitude);
  const savedLongitude = Number(widget.dataset.longitude);
  let hasSavedPin = widget.dataset.latitude !== "" && widget.dataset.longitude !== ""
    && Number.isFinite(savedLatitude) && Number.isFinite(savedLongitude)
    && savedLatitude >= -90 && savedLatitude <= 90
    && savedLongitude >= -180 && savedLongitude <= 180;
  const savedPinInsideLianga = hasSavedPin
    ? await window.Eat2GoLiangaArea.containsPoint(savedLatitude, savedLongitude)
    : false;
  const invalidSavedPin = hasSavedPin && !savedPinInsideLianga;
  if (invalidSavedPin) {
    hasSavedPin = false;
    latitudeInput.value = "";
    longitudeInput.value = "";
    widget.dataset.latitude = "";
    widget.dataset.longitude = "";
    clearButton.hidden = true;
    status.textContent = "The saved pin is outside Lianga. Choose a new pin inside the boundary and save the profile.";
  }

  const map = L.map(canvas, { scrollWheelZoom: false, maxBoundsViscosity: 1 }).setView(
    hasSavedPin ? [savedLatitude, savedLongitude] : liangaCenter,
    hasSavedPin ? 17 : 14
  );
  const boundaryLayer = L.geoJSON(boundary.feature, {
    interactive: false,
    style: { color: "#e68119", weight: 2, opacity: 0.9, fillOpacity: 0.02 }
  }).addTo(map);
  map.setMaxBounds(boundaryLayer.getBounds().pad(0.03));
  const tiles = L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 19,
    attribution: "&copy; OpenStreetMap contributors"
  }).addTo(map);
  let marker = null;

  function showPin(latitude, longitude) {
    const point = [latitude, longitude];
    if (!marker) {
      marker = L.marker(point, {
        draggable: true,
        title: "Store pickup location",
        alt: "Store pickup location"
      }).addTo(map).bindPopup("Store pickup location");
      marker.on("dragend", async () => {
        const moved = marker.getLatLng();
        if (!await window.Eat2GoLiangaArea.containsPoint(moved.lat, moved.lng)) {
          marker.setLatLng([Number(latitudeInput.value), Number(longitudeInput.value)]);
          status.textContent = "The store pin must stay inside Lianga, Surigao del Sur.";
          return;
        }
        showPin(moved.lat, moved.lng);
      });
    } else {
      marker.setLatLng(point);
    }

    latitudeInput.value = latitude.toFixed(7);
    longitudeInput.value = longitude.toFixed(7);
    widget.dataset.latitude = latitudeInput.value;
    widget.dataset.longitude = longitudeInput.value;
    clearButton.hidden = false;
    status.textContent = `Store pin selected at ${latitude.toFixed(5)}, ${longitude.toFixed(5)}. Save your store profile to publish this pickup location.`;
  }

  function clearPin() {
    if (marker) {
      map.removeLayer(marker);
      marker = null;
    }
    latitudeInput.value = "";
    longitudeInput.value = "";
    widget.dataset.latitude = "";
    widget.dataset.longitude = "";
    clearButton.hidden = true;
    status.textContent = "Store pin cleared. Save your store profile to remove the published pickup location.";
  }

  if (hasSavedPin) {
    marker = L.marker([savedLatitude, savedLongitude], {
      draggable: true,
      title: "Saved store pickup location",
      alt: "Saved store pickup location"
    }).addTo(map).bindPopup("Store pickup location");
    marker.on("dragend", async () => {
      const moved = marker.getLatLng();
      if (!await window.Eat2GoLiangaArea.containsPoint(moved.lat, moved.lng)) {
        marker.setLatLng([Number(latitudeInput.value), Number(longitudeInput.value)]);
        status.textContent = "The store pin must stay inside Lianga, Surigao del Sur.";
        return;
      }
      showPin(moved.lat, moved.lng);
    });
  }

  map.on("click", async event => {
    if (!await window.Eat2GoLiangaArea.containsPoint(event.latlng.lat, event.latlng.lng)) {
      status.textContent = "Choose a store entrance inside Lianga, Surigao del Sur.";
      return;
    }
    showPin(event.latlng.lat, event.latlng.lng);
  });
  clearButton.addEventListener("click", clearPin);
  tiles.on("tileerror", () => {
    status.textContent = "Street map tiles could not load. Check your internet connection; any saved pin is unchanged.";
  });
})();
