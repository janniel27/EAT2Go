(function () {
  "use strict";

  function initializeDeliveryCameras() {
    document.querySelectorAll("[data-delivery-camera]").forEach((widget) => {
      const form = widget.closest("form");
      const fileInput = widget.querySelector('input[type="file"][name="proof_image"]');
      const openButton = widget.querySelector("[data-camera-open]");
      const captureButton = widget.querySelector("[data-camera-capture]");
      const retakeButton = widget.querySelector("[data-camera-retake]");
      const video = widget.querySelector("[data-camera-video]");
      const photo = widget.querySelector("[data-camera-photo]");
      const status = widget.querySelector("[data-camera-status]");
      let stream = null;
      let previewUrl = null;

      if (!form || !fileInput || !openButton || !captureButton || !retakeButton || !video || !photo || !status) return;

      function setStatus(message) {
        status.textContent = message;
      }

      function stopCamera() {
        if (stream) {
          stream.getTracks().forEach((track) => track.stop());
          stream = null;
        }
        video.srcObject = null;
        video.hidden = true;
        captureButton.hidden = true;
        captureButton.disabled = true;
      }

      function clearPhoto() {
        if (previewUrl) {
          URL.revokeObjectURL(previewUrl);
          previewUrl = null;
        }
        photo.removeAttribute("src");
        photo.hidden = true;
      }

      function showPhoto(file) {
        clearPhoto();
        previewUrl = URL.createObjectURL(file);
        photo.src = previewUrl;
        photo.hidden = false;
        openButton.hidden = true;
        captureButton.hidden = true;
        retakeButton.hidden = false;
      }

      async function openCamera() {
        stopCamera();
        clearPhoto();
        fileInput.value = "";
        retakeButton.hidden = true;
        openButton.hidden = false;
        openButton.disabled = true;

        if (!window.isSecureContext) {
          setStatus("Camera access requires HTTPS or localhost. Open this site securely, or choose a photo below.");
          openButton.disabled = false;
          return;
        }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          setStatus("This browser cannot open the camera. Choose a photo below instead.");
          openButton.disabled = false;
          return;
        }

        setStatus("Requesting camera access. Allow permission in your browser to continue.");
        try {
          stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: "environment" } },
            audio: false
          });
          video.srcObject = stream;
          video.hidden = false;
          await video.play();
          openButton.hidden = true;
          captureButton.hidden = false;
          captureButton.disabled = false;
          setStatus("Camera is ready. Frame the delivery proof and take a photo.");
        } catch (error) {
          stopCamera();
          openButton.disabled = false;
          if (error && (error.name === "NotAllowedError" || error.name === "SecurityError")) {
            setStatus("Camera permission was denied. Allow camera access in this site's browser settings, then retry or choose a photo below.");
          } else if (error && error.name === "NotFoundError") {
            setStatus("No camera was found. Choose a photo below instead.");
          } else if (error && error.name === "NotReadableError") {
            setStatus("The camera is being used by another app. Close it and try again, or choose a photo below.");
          } else {
            setStatus("Could not open the camera. Check its permission and try again, or choose a photo below.");
          }
        }
      }

      openButton.addEventListener("click", openCamera);
      retakeButton.addEventListener("click", openCamera);

      captureButton.addEventListener("click", () => {
        const width = video.videoWidth;
        const height = video.videoHeight;
        const context = document.createElement("canvas").getContext("2d");
        if (!width || !height || !context) {
          setStatus("The camera image is not ready yet. Wait a moment and try again.");
          return;
        }

        const scale = Math.min(1, 6000 / Math.max(width, height));
        const canvas = context.canvas;
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        captureButton.disabled = true;
        setStatus("Saving the photo...");

        canvas.toBlob((blob) => {
          if (!blob || typeof DataTransfer === "undefined" || typeof File === "undefined") {
            stopCamera();
            openButton.hidden = false;
            captureButton.disabled = false;
            setStatus("This browser could not prepare the camera photo. Choose a photo below instead.");
            return;
          }
          try {
            const photoFile = new File([blob], "delivery-proof.jpg", {
              type: "image/jpeg",
              lastModified: Date.now()
            });
            const transfer = new DataTransfer();
            transfer.items.add(photoFile);
            fileInput.files = transfer.files;
            showPhoto(photoFile);
            stopCamera();
            setStatus("Photo captured and ready to submit.");
          } catch (error) {
            stopCamera();
            openButton.hidden = false;
            captureButton.disabled = false;
            setStatus("Could not attach the camera photo. Choose a photo below instead.");
          }
        }, "image/jpeg", 0.88);
      });

      fileInput.addEventListener("change", () => {
        const selectedFile = fileInput.files && fileInput.files[0];
        if (!selectedFile) return;
        stopCamera();
        showPhoto(selectedFile);
        setStatus("Photo selected and ready to submit.");
      });

      form.addEventListener("submit", stopCamera);
      window.addEventListener("pagehide", stopCamera);
    });
  }

  function initializeDeliveryLocations() {
    document.querySelectorAll("form[data-delivery-location]").forEach((form) => {
      const deliveryId = form.getAttribute("data-delivery-id");
      const status = form.querySelector("[data-location-status]");
      const distanceMethod = form.querySelector('input[name="distance_method"]');
      const pickupLatitude = form.querySelector('input[name="pickup_latitude"]');
      const pickupLongitude = form.querySelector('input[name="pickup_longitude"]');
      const dropoffLatitude = form.querySelector('input[name="dropoff_latitude"]');
      const dropoffLongitude = form.querySelector('input[name="dropoff_longitude"]');
      const manualDistance = form.querySelector('input[name="manual_distance_km"]');
      const storageKey = `eat2go.delivery.${deliveryId}.pickup`;

      if (!deliveryId || !status || !distanceMethod || !pickupLatitude || !pickupLongitude || !dropoffLatitude || !dropoffLongitude) return;

      function setStatus(message) {
        status.textContent = message;
      }

      function getPickup() {
        try {
          const value = sessionStorage.getItem(storageKey);
          if (!value) return null;
          const pickup = JSON.parse(value);
          if (!Number.isFinite(pickup.latitude) || !Number.isFinite(pickup.longitude)
            || pickup.latitude < -90 || pickup.latitude > 90
            || pickup.longitude < -180 || pickup.longitude > 180) return null;
          return pickup;
        } catch (error) {
          return null;
        }
      }

      form.addEventListener("submit", (event) => {
        if (form.dataset.locationReady === "true") {
          delete form.dataset.locationReady;
          return;
        }
        if (form.dataset.locationPending === "true") {
          event.preventDefault();
          return;
        }

        const submitter = event.submitter || document.activeElement;
        const nextStatus = submitter && submitter.name === "status" ? submitter.value : "";
        if (nextStatus !== "In Transit" && nextStatus !== "Delivered") return;
        event.preventDefault();
        if (!submitter || typeof form.requestSubmit !== "function") {
          setStatus("This browser cannot capture the delivery location. Refresh or use a supported browser.");
          return;
        }

        form.dataset.locationPending = "true";
        submitter.disabled = true;
        const resumeSubmit = () => {
          form.dataset.locationPending = "false";
          form.dataset.locationReady = "true";
          submitter.disabled = false;
          form.requestSubmit(submitter);
        };
        const resumeAfterLocationError = (message) => {
          setStatus(message);
          form.dataset.locationPending = "false";
          submitter.disabled = false;
        };

        if (nextStatus === "In Transit") {
          if (!navigator.geolocation) {
            resumeAfterLocationError("Location is unavailable. Pickup status can continue; enter distance manually when completing this delivery.");
            resumeSubmit();
            return;
          }
          setStatus("Requesting pickup location permission. The pickup point stays in this browser.");
          navigator.geolocation.getCurrentPosition(async (position) => {
            const pickup = {
              latitude: position.coords.latitude,
              longitude: position.coords.longitude
            };
            let pickupInsideLianga = false;
            try {
              pickupInsideLianga = Boolean(window.Eat2GoLiangaArea)
                && await window.Eat2GoLiangaArea.containsPoint(pickup.latitude, pickup.longitude);
            } catch (error) {
              resumeAfterLocationError("The Lianga boundary could not be verified. Pickup status will continue without a saved GPS point.");
              resumeSubmit();
              return;
            }
            if (!pickupInsideLianga) {
              setStatus("The pickup pin must be inside Lianga. Pickup status will continue without a saved GPS point.");
              resumeSubmit();
              return;
            }
            try {
              sessionStorage.setItem(storageKey, JSON.stringify(pickup));
              setStatus("Pickup location saved in this browser only. Allow location again at drop-off for an estimate.");
            } catch (error) {
              setStatus("Pickup location could not be saved in this browser. Enter distance manually at drop-off.");
            }
            resumeSubmit();
          }, () => {
            resumeAfterLocationError("Location permission was unavailable. Pickup status will continue; enter distance manually when completing this delivery.");
            resumeSubmit();
          }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
          return;
        }

        const manualValue = manualDistance ? manualDistance.value.trim() : "";
        if (manualValue !== "") {
          const manualKilometers = Number(manualValue);
          if (!Number.isFinite(manualKilometers) || manualKilometers < 0 || manualKilometers > 1000) {
            resumeAfterLocationError("Enter a manual distance from 0 to 1,000 km.");
            if (manualDistance) manualDistance.focus();
            return;
          }
          distanceMethod.value = "manual";
          setStatus("Using the manually entered trip distance.");
          resumeSubmit();
          return;
        }

        const pickup = getPickup();
        if (!pickup) {
          resumeAfterLocationError("Pickup location was not saved in this browser. Enter the trip distance manually to complete this delivery.");
          if (manualDistance) manualDistance.focus();
          return;
        }
        if (!navigator.geolocation) {
          resumeAfterLocationError("Location is unavailable. Enter the trip distance manually to complete this delivery.");
          if (manualDistance) manualDistance.focus();
          return;
        }
        setStatus("Requesting drop-off location permission. GPS points will only be sent to EAT2Go for calculation.");
        navigator.geolocation.getCurrentPosition(async (position) => {
          const dropoff = { latitude: position.coords.latitude, longitude: position.coords.longitude };
          let gpsIsInsideLianga = false;
          try {
            gpsIsInsideLianga = Boolean(window.Eat2GoLiangaArea)
              && await window.Eat2GoLiangaArea.containsPoint(pickup.latitude, pickup.longitude)
              && await window.Eat2GoLiangaArea.containsPoint(dropoff.latitude, dropoff.longitude);
          } catch (error) {
            resumeAfterLocationError("The Lianga boundary could not be verified. Enter the trip distance manually to complete this delivery.");
            if (manualDistance) manualDistance.focus();
            return;
          }
          if (!gpsIsInsideLianga) {
            resumeAfterLocationError("Pickup and drop-off GPS points must be inside Lianga. Enter the trip distance manually to complete this delivery.");
            if (manualDistance) manualDistance.focus();
            return;
          }
          pickupLatitude.value = String(pickup.latitude);
          pickupLongitude.value = String(pickup.longitude);
          dropoffLatitude.value = String(dropoff.latitude);
          dropoffLongitude.value = String(dropoff.longitude);
          distanceMethod.value = "gps";
          setStatus("EAT2Go calculates straight-line payout distance. OpenStreetMap tile requests may reveal the displayed area; no turn-by-turn route is calculated.");
          resumeSubmit();
        }, () => {
          resumeAfterLocationError("Drop-off location permission was unavailable. Enter the trip distance manually to complete this delivery.");
          if (manualDistance) manualDistance.focus();
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
      });
    });

    document.querySelectorAll('[data-delivery-status="Delivered"][data-delivery-id]').forEach((delivery) => {
      try {
        sessionStorage.removeItem(`eat2go.delivery.${delivery.getAttribute("data-delivery-id")}.pickup`);
      } catch (error) {
        // The current delivery remains usable if browser storage is disabled.
      }
    });
  }

  function initializeStreetMaps() {
    document.querySelectorAll("[data-street-map]").forEach(async (widget) => {
      const deliveryId = widget.getAttribute("data-delivery-id");
      const canvas = widget.querySelector("[data-street-map-canvas]");
      const fitButton = widget.querySelector("[data-street-map-fit]");
      const locateButton = widget.querySelector("[data-street-map-locate]");
      const directions = widget.querySelector("[data-street-map-directions]");
      const result = widget.querySelector("[data-street-map-result]");
      const storageKey = `eat2go.delivery.${deliveryId}.pickup`;

      if (!deliveryId || !canvas || !fitButton || !locateButton || !result) return;
      if (typeof L === "undefined") {
        result.textContent = "The street map library did not load. Check your internet connection and reload this page.";
        return;
      }
      if (!window.Eat2GoLiangaArea) {
        result.textContent = "Lianga boundary validation is unavailable. Refresh to reload this map.";
        return;
      }

      let boundary;
      try {
        boundary = await window.Eat2GoLiangaArea.ready;
      } catch (error) {
        result.textContent = error instanceof Error
          ? `Lianga map boundary could not load: ${error.message}`
          : "Lianga map boundary could not load. Check your connection and refresh.";
        return;
      }

      const defaultCenter = [8.6330237, 126.0934758];
      const map = L.map(canvas, { scrollWheelZoom: false, maxBoundsViscosity: 1 }).setView(defaultCenter, 14);
      const boundaryLayer = L.geoJSON(boundary.feature, {
        interactive: false,
        style: { color: "#e68119", weight: 2, opacity: 0.9, fillOpacity: 0.02 }
      }).addTo(map);
      map.setMaxBounds(boundaryLayer.getBounds().pad(0.03));
      const tiles = L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'
      }).addTo(map);
      L.control.scale({ metric: true, imperial: false, position: "bottomleft" }).addTo(map);

      const markerSymbols = { customer: "⌂", pickup: "📦", rider: "🛵", store: "🍴" };
      const icons = {
        customer: L.divIcon({ className: "rider-map-marker rider-map-marker--customer", html: `<span><b aria-hidden="true">${markerSymbols.customer}</b></span>`, iconSize: [40, 44], iconAnchor: [20, 42] }),
        pickup: L.divIcon({ className: "rider-map-marker rider-map-marker--pickup", html: `<span><b aria-hidden="true">${markerSymbols.pickup}</b></span>`, iconSize: [40, 44], iconAnchor: [20, 42] }),
        rider: L.divIcon({ className: "rider-map-marker rider-map-marker--rider", html: `<span><b aria-hidden="true">${markerSymbols.rider}</b></span>`, iconSize: [40, 44], iconAnchor: [20, 42] }),
        store: L.divIcon({ className: "rider-map-marker rider-map-marker--store", html: `<span><b aria-hidden="true">${markerSymbols.store}</b></span>`, iconSize: [40, 44], iconAnchor: [20, 42] })
      };
      let customerMarker = null;
      let pickupMarker = null;
      let storeMarker = null;
      let riderMarker = null;
      let routeLayers = [];
      let routeRequestVersion = 0;
      let routeMessage = "";
      let routeIsError = false;
      let currentLocation = readPoint(widget, "riderLatitude", "riderLongitude");
      if (currentLocation) {
        const accuracy = Number(widget.dataset.riderAccuracy);
        if (Number.isFinite(accuracy) && accuracy >= 0) currentLocation.accuracy = accuracy;
      }
      let tileError = false;
      let locationMessage = "";

      function readPoint(element, latitudeAttribute, longitudeAttribute) {
        const latitudeValue = element.dataset[latitudeAttribute];
        const longitudeValue = element.dataset[longitudeAttribute];
        if (!latitudeValue || !longitudeValue) return null;
        const latitude = Number(latitudeValue);
        const longitude = Number(longitudeValue);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
          || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) return null;
        if (!window.Eat2GoLiangaArea.containsPointSync(latitude, longitude)) return null;
        return { latitude, longitude };
      }

      function getPickup() {
        try {
          const value = sessionStorage.getItem(storageKey);
          if (!value) return null;
          const pickup = JSON.parse(value);
          if (!Number.isFinite(pickup.latitude) || !Number.isFinite(pickup.longitude)
            || pickup.latitude < -90 || pickup.latitude > 90
            || pickup.longitude < -180 || pickup.longitude > 180) return null;
          if (!window.Eat2GoLiangaArea.containsPointSync(pickup.latitude, pickup.longitude)) return null;
          return pickup;
        } catch (error) {
          return null;
        }
      }

      function getStorePin() {
        return readPoint(widget, "storeLatitude", "storeLongitude");
      }

      function getCustomerPin() {
        return readPoint(widget, "customerLatitude", "customerLongitude");
      }

      function formatCoordinates(point) {
        return `${point.latitude.toFixed(5)}, ${point.longitude.toFixed(5)}`;
      }

      function setMarker(marker, point, icon, title) {
        if (!point) {
          if (marker) map.removeLayer(marker);
          return null;
        }
        if (marker) {
          marker.setLatLng([point.latitude, point.longitude]);
          return marker;
        }
        return L.marker([point.latitude, point.longitude], {
          icon,
          title,
          alt: title
        }).addTo(map).bindPopup(title);
      }

      function getPoints() {
        const points = [];
        const store = getStorePin();
        const pickup = getPickup();
        const customer = getCustomerPin();
        if (store) points.push({ point: store, type: "store", label: "Store pickup" });
        if (pickup) points.push({ point: pickup, type: "pickup", label: "Pickup GPS" });
        if (currentLocation) points.push({ point: currentLocation, type: "rider", label: "Rider current location" });
        if (customer) points.push({ point: customer, type: "customer", label: "Customer delivery pin" });
        return { pickup, customer, points };
      }

      function fitPoints(points) {
        if (!points.length) {
          map.setView(defaultCenter, 14);
        } else if (points.length === 1) {
          map.setView([points[0].point.latitude, points[0].point.longitude], 16);
        } else {
          map.fitBounds(L.latLngBounds(points.map(({ point }) => [point.latitude, point.longitude])), {
            padding: [36, 36],
            maxZoom: 16,
            animate: false
          });
        }
      }

      function updateStatus(pickup, customer) {
        const details = [];
        details.push("Map restricted to Lianga, Surigao del Sur.");
        if (locationMessage) details.push(locationMessage);
        if (customer) details.push(`Customer GPS: ${formatCoordinates(customer)}.`);
        else details.push("Customer GPS pin not shared; the written address is not geocoded.");
        if (pickup) details.push(`Pickup GPS: ${formatCoordinates(pickup)}.`);
        if (currentLocation) {
          const accuracy = Number.isFinite(currentLocation.accuracy)
            ? ` (about ±${Math.round(currentLocation.accuracy)} m accuracy)`
            : "";
          const updatedAt = widget.dataset.riderUpdatedAt;
          details.push(`Rider GPS: ${formatCoordinates(currentLocation)}${accuracy}${updatedAt ? ` · last shared ${updatedAt}` : ""}.`);
        }
        if (routeMessage) details.push(routeMessage);
        if (!pickup && !customer && !currentLocation && !getStorePin()) {
          details.push("Showing the Lianga area until a GPS point is available.");
        }
        if (tileError) details.unshift("Street tiles failed to load; check your internet connection.");
        result.textContent = details.join(" ");
        result.classList.toggle("is-error", routeIsError || tileError);
      }

      function buildRoutePlan(pickup, customer) {
        const store = getStorePin();
        const riderPoint = currentLocation || pickup;
        const storeKey = store ? `${store.latitude.toFixed(5)},${store.longitude.toFixed(5)}` : "no-store";
        if (!customer) return null;
        if (store && riderPoint) {
          if (window.Eat2GoRoadRouter?.distanceMeters(store, riderPoint) > 25) {
            return {
              points: [store, riderPoint, customer],
              labels: ["Store to rider", "Rider to customer"],
              cacheKey: `rider-${deliveryId}-store-rider-customer-${storeKey}-${customer.latitude.toFixed(5)},${customer.longitude.toFixed(5)}`
            };
          }
          return {
            points: [store, customer],
            labels: ["Store to customer"],
            cacheKey: `rider-${deliveryId}-store-customer-${storeKey}-${customer.latitude.toFixed(5)},${customer.longitude.toFixed(5)}`
          };
        }
        if (riderPoint) {
          return {
            points: [riderPoint, customer],
            labels: [currentLocation ? "Rider to customer" : "Pickup GPS to customer"],
            cacheKey: `rider-${deliveryId}-rider-customer-${storeKey}-${customer.latitude.toFixed(5)},${customer.longitude.toFixed(5)}`
          };
        }
        if (store) {
          return {
            points: [store, customer],
            labels: ["Store to customer"],
            cacheKey: `rider-${deliveryId}-store-customer-${storeKey}-${customer.latitude.toFixed(5)},${customer.longitude.toFixed(5)}`
          };
        }
        return null;
      }

      function updateRoadRoute(pickup, customer, fit) {
        routeRequestVersion += 1;
        const requestVersion = routeRequestVersion;
        if (directions) directions.hidden = true;
        routeLayers.forEach(layer => map.removeLayer(layer));
        routeLayers = [];
        const plan = buildRoutePlan(pickup, customer);
        const origin = currentLocation || pickup || getStorePin();
        if (directions && origin && customer) {
          const query = new URLSearchParams({
            api: "1",
            origin: `${origin.latitude},${origin.longitude}`,
            destination: `${customer.latitude},${customer.longitude}`,
            travelmode: "driving"
          });
          directions.href = `https://www.google.com/maps/dir/?${query.toString()}`;
        }

        if (!plan) {
          routeMessage = customer
            ? "A store pin or rider GPS location is needed to calculate a road route."
            : "The customer must share a GPS pin before a road route can be calculated.";
          routeIsError = false;
          updateStatus(pickup, customer);
          return;
        }
        if (!window.Eat2GoRoadRouter) {
          routeMessage = "Road routing is unavailable. The location pins are still shown.";
          routeIsError = true;
          updateStatus(pickup, customer);
          return;
        }

        routeMessage = "Calculating road route…";
        routeIsError = false;
        updateStatus(pickup, customer);
        window.Eat2GoRoadRouter.getRoute(plan.points, plan.cacheKey).then(route => {
          if (routeRequestVersion !== requestVersion) return;
          const routeCoordinates = [];
          route.legs.forEach((leg, index) => {
            routeLayers.push(L.polyline(leg.coordinates, {
              color: ["#ff8900", "#7897bd"][Math.min(index, 1)],
              weight: 6,
              opacity: 0.9,
              lineCap: "round",
              lineJoin: "round"
            }).addTo(map));
            routeCoordinates.push(...leg.coordinates);
          });
          if (fit && routeCoordinates.length) {
            const bounds = [
              ...getPoints().points.map(({ point }) => [point.latitude, point.longitude]),
              ...routeCoordinates
            ];
            map.fitBounds(L.latLngBounds(bounds), { padding: [36, 36], maxZoom: 16, animate: false });
          }
          const router = window.Eat2GoRoadRouter;
          if (directions) directions.hidden = false;
          routeMessage = `Road route: ${route.legs.map((leg, index) =>
            `${plan.labels[index]} ${router.distanceLabel(leg.distanceMeters)}, about ${router.durationLabel(leg.durationSeconds)}`
          ).join("; ")}. Traffic is not included.`;
          routeIsError = false;
          updateStatus(pickup, customer);
        }).catch(error => {
          if (routeRequestVersion !== requestVersion) return;
          routeMessage = error instanceof Error ? error.message : "Road routing failed. The location pins are still shown.";
          routeIsError = true;
          updateStatus(pickup, customer);
        });
      }

      function render(fit = true) {
        const { pickup, customer, points } = getPoints();
        const store = getStorePin();
        storeMarker = setMarker(storeMarker, store, icons.store, "Store");
        pickupMarker = setMarker(pickupMarker, pickup, icons.pickup, "Pickup GPS");
        customerMarker = setMarker(customerMarker, customer, icons.customer, "Customer delivery pin");
        riderMarker = setMarker(riderMarker, currentLocation, icons.rider, "Rider current location");
        if (fit) fitPoints(points);
        updateStatus(pickup, customer);
        updateRoadRoute(pickup, customer, fit);
      }

      fitButton.addEventListener("click", () => render(true));
      locateButton.addEventListener("click", () => {
        if (!window.isSecureContext || !navigator.geolocation) {
          locationMessage = "GPS needs a secure connection and a location-capable browser.";
          updateStatus(getPickup(), getCustomerPin());
          return;
        }

        locateButton.disabled = true;
        locationMessage = "Requesting rider GPS permission…";
        updateStatus(getPickup(), getCustomerPin());
        navigator.geolocation.getCurrentPosition((position) => {
          locateButton.disabled = false;
          const { latitude, longitude, accuracy } = position.coords;
          if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
            || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
            locationMessage = "The device returned an invalid GPS location.";
            updateStatus(getPickup(), getCustomerPin());
            return;
          }
          if (!window.Eat2GoLiangaArea.containsPointSync(latitude, longitude)) {
            locationMessage = "Rider GPS must be inside Lianga, Surigao del Sur.";
            updateStatus(getPickup(), getCustomerPin());
            return;
          }
          currentLocation = { latitude, longitude, accuracy };
          locationMessage = "";
          render(true);
        }, (error) => {
          locateButton.disabled = false;
          if (error && error.code === 1) {
            locationMessage = "Location permission was denied. Allow access in browser settings to show rider GPS.";
          } else if (error && error.code === 3) {
            locationMessage = "The GPS request timed out. Check device location services and try again.";
          } else {
            locationMessage = "Could not read rider GPS. Check device location services and try again.";
          }
          updateStatus(getPickup(), getCustomerPin());
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
      });

      window.addEventListener("eat2go:rider-location-updated", event => {
        const point = event.detail;
        if (!point || !Number.isFinite(point.latitude) || !Number.isFinite(point.longitude)
          || point.latitude < -90 || point.latitude > 90
          || point.longitude < -180 || point.longitude > 180) return;
        if (!window.Eat2GoLiangaArea.containsPointSync(point.latitude, point.longitude)) {
          locationMessage = "An out-of-area rider GPS update was ignored.";
          updateStatus(getPickup(), getCustomerPin());
          return;
        }
        currentLocation = point;
        if (Number.isFinite(point.accuracy)) widget.dataset.riderAccuracy = String(point.accuracy);
        if (point.updatedAt) widget.dataset.riderUpdatedAt = point.updatedAt;
        locationMessage = "";
        render(false);
      });

      tiles.on("tileerror", () => {
        tileError = true;
        updateStatus(getPickup(), getCustomerPin());
      });
      render();
      window.requestAnimationFrame(() => map.invalidateSize());
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => {
      initializeDeliveryCameras();
      initializeDeliveryLocations();
      initializeStreetMaps();
    }, { once: true });
  } else {
    initializeDeliveryCameras();
    initializeDeliveryLocations();
    initializeStreetMaps();
  }
})();
