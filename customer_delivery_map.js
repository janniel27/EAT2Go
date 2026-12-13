(() => {
  const routeColors = ["#ff8900", "#7897bd"];
  const markerSymbols = { store: "🍴", rider: "🛵", customer: "⌂" };
  let map = null;
  let mapOrderId = null;
  let previousView = null;
  let routeRequestVersion = 0;

  function readPoint(container, latitudeAttribute, longitudeAttribute) {
    const latitudeValue = container.dataset[latitudeAttribute];
    const longitudeValue = container.dataset[longitudeAttribute];
    if (!latitudeValue || !longitudeValue) return null;
    const latitude = Number(latitudeValue);
    const longitude = Number(longitudeValue);
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
      || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) return null;
    return { latitude, longitude };
  }

  function makeIcon(type, label) {
    return L.divIcon({
      className: `customer-delivery-marker customer-delivery-marker--${type}`,
      html: `<span><b aria-hidden="true">${markerSymbols[type]}</b></span>`,
      iconSize: [40, 44],
      iconAnchor: [20, 42],
      popupAnchor: [0, -40],
      alt: label
    });
  }

  function destroyCustomerDeliveryMap() {
    routeRequestVersion += 1;
    if (!map) return;
    previousView = {
      orderId: mapOrderId,
      center: map.getCenter(),
      zoom: map.getZoom()
    };
    map.stop();
    map.remove();
    map = null;
    mapOrderId = null;
  }

  async function initializeCustomerDeliveryMap(root = document) {
    const container = root.querySelector?.("[data-customer-delivery-map]");
    if (!container) return;
    const status = root.querySelector("[data-customer-map-status]");
    if (!window.L) {
      if (status) status.textContent = "Map unavailable. Check your connection and refresh.";
      return;
    }

    destroyCustomerDeliveryMap();
    const initializationVersion = routeRequestVersion;
    if (!window.Eat2GoLiangaArea) {
      if (status) status.textContent = "Lianga boundary validation is unavailable. Refresh to reload the map.";
      return;
    }

    let boundary;
    try {
      boundary = await window.Eat2GoLiangaArea.ready;
    } catch (error) {
      if (routeRequestVersion === initializationVersion && status) {
        status.textContent = error instanceof Error
          ? `Lianga map boundary could not load: ${error.message}`
          : "Lianga map boundary could not load. Check your connection and refresh.";
      }
      return;
    }
    if (routeRequestVersion !== initializationVersion) return;

    const orderId = Number(container.dataset.orderId);
    const rawStore = readPoint(container, "storeLatitude", "storeLongitude");
    const rawRider = readPoint(container, "riderLatitude", "riderLongitude");
    const rawCustomer = readPoint(container, "customerLatitude", "customerLongitude");
    const pointIsInside = point => point
      ? window.Eat2GoLiangaArea.containsPoint(point.latitude, point.longitude)
      : Promise.resolve(false);
    const [storeInside, riderInside, customerInside] = await Promise.all([
      pointIsInside(rawStore),
      pointIsInside(rawRider),
      pointIsInside(rawCustomer)
    ]);
    if (routeRequestVersion !== initializationVersion) return;
    const store = storeInside ? rawStore : null;
    const rider = riderInside ? rawRider : null;
    const customer = customerInside ? rawCustomer : null;
    const hasOutOfAreaPoint = (rawStore && !storeInside)
      || (rawRider && !riderInside)
      || (rawCustomer && !customerInside);
    const orderStatus = container.dataset.orderStatus;
    const deliveryStatus = container.dataset.deliveryStatus;
    const routeActive = !["Delivered", "Cancelled"].includes(orderStatus)
      && !["Delivered", "Failed"].includes(deliveryStatus)
      && (orderStatus === "Out for Delivery" || ["Picked Up", "In Transit"].includes(deliveryStatus));
    const mapPoints = [
      ...(store ? [{ point: store, type: "store", label: "Store" }] : []),
      ...(rider ? [{ point: rider, type: "rider", label: "Rider" }] : []),
      ...(customer ? [{ point: customer, type: "customer", label: "Your delivery pin" }] : [])
    ];
    const directions = root.querySelector("[data-customer-directions]");
    if (directions) directions.hidden = true;
    const keepPreviousView = previousView && previousView.orderId === orderId;
    let tileError = false;
    let baseStatus = "";
    let routeMessage = "";
    let routeError = false;

    function updateStatus() {
      if (!status) return;
      status.textContent = [baseStatus, tileError ? "Map tiles unavailable; check your connection." : "", routeMessage]
        .filter(Boolean)
        .join(" ");
      status.classList.toggle("is-error", routeError || tileError);
    }

    map = L.map(container, { scrollWheelZoom: false, maxBoundsViscosity: 1 });
    const activeMap = map;
    const boundaryLayer = L.geoJSON(boundary.feature, {
      interactive: false,
      style: { color: "#e68119", weight: 2, opacity: 0.9, fillOpacity: 0.02 }
    }).addTo(map);
    const liangaBounds = boundaryLayer.getBounds();
    map.setMaxBounds(liangaBounds.pad(0.03));
    const tiles = L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
      maxZoom: 19,
      attribution: "&copy; OpenStreetMap contributors"
    }).addTo(map);
    tiles.on("tileerror", () => {
      if (map !== activeMap) return;
      tileError = true;
      updateStatus();
    });

    mapPoints.forEach(({ point, type, label }) => {
      L.marker([point.latitude, point.longitude], {
        icon: makeIcon(type, label),
        title: label,
        alt: label
      }).addTo(map).bindPopup(label);
    });

    mapOrderId = orderId;
    if (mapPoints.length === 0) {
      map.fitBounds(liangaBounds, { padding: [20, 20], maxZoom: 12, animate: false });
    } else if (keepPreviousView) {
      map.setView(previousView.center, previousView.zoom);
      const allPointsVisible = mapPoints.every(({ point }) => map.getBounds().contains([point.latitude, point.longitude]));
      if (!allPointsVisible && mapPoints.length === 1) {
        const point = mapPoints[0].point;
        map.setView([point.latitude, point.longitude], 16);
      } else if (!allPointsVisible) {
        map.fitBounds(L.latLngBounds(mapPoints.map(({ point }) => [point.latitude, point.longitude])), {
          padding: [30, 30],
          maxZoom: 16,
          animate: false
        });
      }
    } else if (mapPoints.length === 1) {
      const point = mapPoints[0].point;
      map.setView([point.latitude, point.longitude], 16);
    } else {
      map.fitBounds(L.latLngBounds(mapPoints.map(({ point }) => [point.latitude, point.longitude])), {
        padding: [30, 30],
        maxZoom: 16,
        animate: false
      });
    }
    previousView = null;
    window.setTimeout(() => {
      if (map === activeMap) map.invalidateSize();
    }, 100);

    const messages = [];
    messages.push(store ? "Store pin saved." : "No store pin.");
    messages.push(customer ? "Your delivery pin is shown." : "No delivery pin shared.");
    if (rider) {
      const accuracy = Number(container.dataset.riderAccuracy);
      const accuracyText = Number.isFinite(accuracy) && accuracy > 0 ? ` (about ±${Math.round(accuracy)} m accuracy)` : "";
      const updatedAt = container.dataset.riderUpdatedAt;
      messages.push(`Rider live${accuracyText}${updatedAt ? ` · updated ${updatedAt}` : ""}.`);
    } else if (container.dataset.riderAssigned === "true") {
      messages.push("Rider GPS off or stale.");
    } else {
      messages.push("Waiting for rider.");
    }
    if (!mapPoints.length) messages.push("No pins; Lianga shown.");
    messages.push("Map restricted to Lianga, Surigao del Sur.");
    if (hasOutOfAreaPoint) messages.push("A saved pin outside Lianga was hidden.");
    baseStatus = messages.join(" ");
    updateStatus();

    let routePoints = null;
    let routeLabels = [];
    if (customer && store && rider) {
      if (window.Eat2GoRoadRouter?.distanceMeters(store, rider) > 25) {
        routePoints = [store, rider, customer];
        routeLabels = ["Store to rider", "Rider to delivery pin"];
      } else {
        routePoints = [store, customer];
        routeLabels = ["Store to delivery pin"];
      }
    } else if (customer && rider) {
      routePoints = [rider, customer];
      routeLabels = ["Rider to delivery pin"];
    } else if (customer && store) {
      routePoints = [store, customer];
      routeLabels = ["Store to delivery pin"];
    }

    const origin = rider || store;
    if (directions && routeActive && origin && customer) {
      const query = new URLSearchParams({
        api: "1",
        origin: `${origin.latitude},${origin.longitude}`,
        destination: `${customer.latitude},${customer.longitude}`,
        travelmode: "driving"
      });
      directions.href = `https://www.google.com/maps/dir/?${query.toString()}`;
      directions.textContent = "Open in Google Maps";
    }

    if (!routeActive) {
      routeMessage = ["Delivered", "Picked Up", "Cancelled"].includes(orderStatus)
        ? "This delivery is complete; live road routing has stopped."
        : "The road route will appear after the rider picks up the order.";
      updateStatus();
      return;
    }
    if (!customer) {
      routeMessage = "Share your delivery pin to calculate a road route.";
      updateStatus();
      return;
    }
    if (!routePoints) {
      routeMessage = "A saved store pin or live rider location is needed for a road route.";
      updateStatus();
      return;
    }
    const router = window.Eat2GoRoadRouter;
    if (!router) {
      routeMessage = "Road routing is unavailable. The location pins are still shown.";
      routeError = true;
      updateStatus();
      return;
    }

    routeMessage = "Calculating road route…";
    updateStatus();
    const requestVersion = ++routeRequestVersion;
    const storeKey = store ? `${store.latitude.toFixed(5)},${store.longitude.toFixed(5)}` : "no-store";
    const cacheKey = `customer-${orderId}-${routePoints.length}-${storeKey}-${customer.latitude.toFixed(5)},${customer.longitude.toFixed(5)}`;
    router.getRoute(routePoints, cacheKey).then(route => {
      if (map !== activeMap || mapOrderId !== orderId || routeRequestVersion !== requestVersion) return;
      const routeCoordinates = [];
      route.legs.forEach((leg, index) => {
        const line = L.polyline(leg.coordinates, {
          color: routeColors[Math.min(index, routeColors.length - 1)],
          weight: 6,
          opacity: 0.9,
          lineCap: "round",
          lineJoin: "round"
        }).addTo(activeMap);
        routeCoordinates.push(...leg.coordinates);
      });
      if (!keepPreviousView && routeCoordinates.length) {
        const bounds = [
          ...mapPoints.map(({ point }) => [point.latitude, point.longitude]),
          ...routeCoordinates
        ];
        activeMap.fitBounds(L.latLngBounds(bounds), { padding: [34, 34], maxZoom: 16, animate: false });
      }
      if (directions) directions.hidden = false;
      routeMessage = `Road route: ${route.legs.map((leg, index) =>
        `${routeLabels[index]} ${router.distanceLabel(leg.distanceMeters)}, about ${router.durationLabel(leg.durationSeconds)}`
      ).join("; ")}. Rider pin refreshes about every 15 seconds.`;
      routeError = false;
      updateStatus();
    }).catch(error => {
      if (map !== activeMap || mapOrderId !== orderId || routeRequestVersion !== requestVersion) return;
      routeMessage = error instanceof Error ? error.message : "Road routing failed. The location pins are still shown.";
      routeError = true;
      updateStatus();
    });
  }

  window.destroyCustomerDeliveryMap = destroyCustomerDeliveryMap;
  window.initializeCustomerDeliveryMap = initializeCustomerDeliveryMap;
})();
