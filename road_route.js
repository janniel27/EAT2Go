(() => {
  "use strict";

  const endpoint = "https://router.project-osrm.org/route/v1/driving/";
  const cache = new Map();
  const successCacheMs = 25000;
  const failureCacheMs = 8000;

  function isValidCoordinatePair(coordinates) {
    return Array.isArray(coordinates)
      && coordinates.length >= 2
      && Number.isFinite(coordinates[0])
      && Number.isFinite(coordinates[1])
      && coordinates[0] >= -180
      && coordinates[0] <= 180
      && coordinates[1] >= -90
      && coordinates[1] <= 90;
  }

  function asLeafletCoordinates(coordinates) {
    if (!Array.isArray(coordinates)) return [];
    return coordinates
      .filter(isValidCoordinatePair)
      .map(([longitude, latitude]) => [latitude, longitude]);
  }

  async function requestRoute(points) {
    const coordinates = points.map(point => `${point.longitude},${point.latitude}`).join(";");
    const url = `${endpoint}${coordinates}?overview=full&geometries=geojson&steps=true`;
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 12000);
    let response;

    try {
      response = await fetch(url, {
        headers: { Accept: "application/json" },
        cache: "no-store",
        signal: controller.signal
      });
    } catch (error) {
      if (error && error.name === "AbortError") {
        throw new Error("Road routing timed out. The location pins are still shown.");
      }
      throw new Error("The public road-routing service could not be reached. The location pins are still shown.");
    } finally {
      window.clearTimeout(timeout);
    }

    if (!response.ok) {
      throw new Error(`The road-routing service returned HTTP ${response.status}. The location pins are still shown.`);
    }

    let payload;
    try {
      payload = await response.json();
    } catch (error) {
      throw new Error("The road-routing service returned invalid data. The location pins are still shown.");
    }

    const route = Array.isArray(payload?.routes) ? payload.routes[0] : null;
    if (payload?.code !== "Ok" || !route || !Array.isArray(route.legs)) {
      throw new Error("No road route could be found between these pins. The location pins are still shown.");
    }
    if (route.legs.length !== points.length - 1) {
      throw new Error("The road route was incomplete. The location pins are still shown.");
    }

    const overallGeometry = asLeafletCoordinates(route.geometry?.coordinates);
    const routeInsideLianga = await Promise.all(overallGeometry.map(([latitude, longitude]) =>
      window.Eat2GoLiangaArea.containsPoint(latitude, longitude)
    ));
    if (overallGeometry.length < 2 || !routeInsideLianga.every(Boolean)) {
      throw new Error("The road route leaves Lianga. The location pins are still shown.");
    }
    const legs = route.legs.map((leg, index) => {
      const stepCoordinates = Array.isArray(leg.steps)
        ? leg.steps.flatMap(step => step.geometry?.coordinates || [])
        : [];
      let geometry = asLeafletCoordinates(stepCoordinates);
      if (geometry.length < 2 && route.legs.length === 1) geometry = overallGeometry;
      const distanceMeters = Number(leg.distance);
      const durationSeconds = Number(leg.duration);
      if (geometry.length < 2 || !Number.isFinite(distanceMeters) || !Number.isFinite(durationSeconds)) {
        throw new Error(`Road route segment ${index + 1} was incomplete. The location pins are still shown.`);
      }
      return { coordinates: geometry, distanceMeters, durationSeconds };
    });

    const totalDistanceMeters = Number(route.distance);
    const totalDurationSeconds = Number(route.duration);
    if (!Number.isFinite(totalDistanceMeters) || !Number.isFinite(totalDurationSeconds)) {
      throw new Error("The road route has no distance or travel-time estimate.");
    }
    return { legs, totalDistanceMeters, totalDurationSeconds };
  }

  async function getRoute(points, cacheKey) {
    if (!Array.isArray(points) || points.length < 2 || points.length > 3) {
      throw new Error("A road route needs two or three valid location pins.");
    }
    const validPoints = points.every(point => point
      && Number.isFinite(point.latitude)
      && Number.isFinite(point.longitude)
      && point.latitude >= -90
      && point.latitude <= 90
      && point.longitude >= -180
      && point.longitude <= 180);
    if (!validPoints) throw new Error("A road route contains an invalid location pin.");
    if (!window.Eat2GoLiangaArea) {
      throw new Error("Lianga boundary validation is unavailable. The location pins are still shown.");
    }
    const pointsInsideLianga = await Promise.all(points.map(point =>
      window.Eat2GoLiangaArea.containsPoint(point.latitude, point.longitude)
    ));
    if (!pointsInsideLianga.every(Boolean)) {
      throw new Error("All route pins must be inside Lianga, Surigao del Sur.");
    }

    const pointKey = points
      .map(point => `${point.latitude.toFixed(5)},${point.longitude.toFixed(5)}`)
      .join("|");
    const key = `${String(cacheKey || "route")}-${pointKey}`;
    const now = Date.now();
    for (const [cachedKey, entry] of cache) {
      if (now >= entry.expiresAt) cache.delete(cachedKey);
    }
    if (cache.size >= 100) cache.delete(cache.keys().next().value);
    const cached = cache.get(key);
    if (cached && now < cached.expiresAt) {
      return cached.promise || (cached.error ? Promise.reject(cached.error) : Promise.resolve(cached.result));
    }

    const entry = { expiresAt: now + 12000, promise: null, result: null, error: null };
    entry.promise = requestRoute(points).then(result => {
      entry.result = result;
      entry.promise = null;
      entry.expiresAt = Date.now() + successCacheMs;
      return result;
    }).catch(error => {
      entry.error = error instanceof Error ? error : new Error("Road routing failed. The location pins are still shown.");
      entry.promise = null;
      entry.expiresAt = Date.now() + failureCacheMs;
      throw entry.error;
    });
    cache.set(key, entry);
    return entry.promise;
  }

  function distanceLabel(distanceMeters) {
    if (!Number.isFinite(distanceMeters) || distanceMeters < 0) return "Distance unavailable";
    return distanceMeters >= 1000
      ? `${(distanceMeters / 1000).toFixed(distanceMeters >= 10000 ? 0 : 1)} km`
      : `${Math.round(distanceMeters)} m`;
  }

  function durationLabel(durationSeconds) {
    if (!Number.isFinite(durationSeconds) || durationSeconds < 0) return "time unavailable";
    return `${Math.max(1, Math.round(durationSeconds / 60))} min`;
  }

  function distanceMeters(first, second) {
    const radians = value => value * Math.PI / 180;
    const latitudeDelta = radians(second.latitude - first.latitude);
    const longitudeDelta = radians(second.longitude - first.longitude);
    const firstLatitude = radians(first.latitude);
    const secondLatitude = radians(second.latitude);
    const haversine = Math.sin(latitudeDelta / 2) ** 2
      + Math.cos(firstLatitude) * Math.cos(secondLatitude) * Math.sin(longitudeDelta / 2) ** 2;
    const clampedHaversine = Math.min(1, Math.max(0, haversine));
    return 6371000 * 2 * Math.atan2(Math.sqrt(clampedHaversine), Math.sqrt(1 - clampedHaversine));
  }

  window.Eat2GoRoadRouter = Object.freeze({ getRoute, distanceLabel, durationLabel, distanceMeters });
})();
