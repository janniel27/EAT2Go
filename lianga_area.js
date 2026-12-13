(() => {
  "use strict";

  function pointInRing(longitude, latitude, ring) {
    let inside = false;
    for (let index = 0, previousIndex = ring.length - 1; index < ring.length; previousIndex = index++) {
      const current = ring[index];
      const previous = ring[previousIndex];
      const crossProduct = (longitude - previous[0]) * (current[1] - previous[1])
        - (latitude - previous[1]) * (current[0] - previous[0]);
      if (Math.abs(crossProduct) <= 1e-10
        && longitude >= Math.min(previous[0], current[0]) - 1e-10
        && longitude <= Math.max(previous[0], current[0]) + 1e-10
        && latitude >= Math.min(previous[1], current[1]) - 1e-10
        && latitude <= Math.max(previous[1], current[1]) + 1e-10) {
        return true;
      }

      if ((current[1] > latitude) !== (previous[1] > latitude)) {
        const crossingLongitude = (previous[0] - current[0])
          * (latitude - current[1])
          / (previous[1] - current[1])
          + current[0];
        if (longitude < crossingLongitude) inside = !inside;
      }
    }
    return inside;
  }

  function pointInGeometry(geometry, latitude, longitude) {
    const polygons = geometry.type === "Polygon" ? [geometry.coordinates] : geometry.coordinates;
    return polygons.some(polygon => {
      if (!polygon.length || !pointInRing(longitude, latitude, polygon[0])) return false;
      return !polygon.slice(1).some(hole => pointInRing(longitude, latitude, hole));
    });
  }

  function coordinateBounds(coordinates, bounds = { south: 90, west: 180, north: -90, east: -180 }) {
    if (Array.isArray(coordinates) && Number.isFinite(coordinates[0]) && Number.isFinite(coordinates[1])) {
      bounds.west = Math.min(bounds.west, coordinates[0]);
      bounds.east = Math.max(bounds.east, coordinates[0]);
      bounds.south = Math.min(bounds.south, coordinates[1]);
      bounds.north = Math.max(bounds.north, coordinates[1]);
      return bounds;
    }
    if (Array.isArray(coordinates)) coordinates.forEach(child => coordinateBounds(child, bounds));
    return bounds;
  }

  let loadedBoundary = null;
  const boundaryPromise = fetch("lianga_boundary.geojson?v=20261203-lianga-boundary", {
    headers: { Accept: "application/geo+json, application/json" },
    cache: "force-cache"
  }).then(response => {
    if (!response.ok) throw new Error(`Boundary request returned HTTP ${response.status}.`);
    return response.json();
  }).then(collection => {
    const feature = Array.isArray(collection?.features)
      ? collection.features.find(item => item?.properties?.shapeName === "Lianga")
      : null;
    const geometry = feature?.geometry;
    if (!geometry
      || !["Polygon", "MultiPolygon"].includes(geometry.type)
      || !Array.isArray(geometry.coordinates)) {
      throw new Error("The Lianga boundary data is invalid.");
    }
    loadedBoundary = { feature, bounds: coordinateBounds(geometry.coordinates) };
    return loadedBoundary;
  });

  function containsPointSync(latitude, longitude) {
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
      || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
      return false;
    }
    if (!loadedBoundary) throw new Error("The Lianga boundary has not loaded.");
    return pointInGeometry(loadedBoundary.feature.geometry, latitude, longitude);
  }

  async function containsPoint(latitude, longitude) {
    await boundaryPromise;
    return containsPointSync(latitude, longitude);
  }

  window.Eat2GoLiangaArea = Object.freeze({
    ready: boundaryPromise,
    containsPointSync,
    containsPoint,
    getBoundary: () => boundaryPromise.then(result => result.feature),
    getBounds: () => boundaryPromise.then(result => result.bounds)
  });
})();
