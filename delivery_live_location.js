(() => {
  const endpoint = "delivery_location_api.php";
  const widget = document.querySelector("[data-rider-live-location]");
  if (!widget) return;

  const deliveryId = Number(widget.dataset.deliveryId);
  const csrfToken = widget.dataset.csrfToken || "";
  const startButton = widget.querySelector("[data-rider-location-start]");
  const stopButton = widget.querySelector("[data-rider-location-stop]");
  const status = widget.querySelector("[data-rider-location-status]");
  if (!Number.isSafeInteger(deliveryId) || deliveryId < 1 || !startButton || !stopButton || !status) return;

  let sharing = false;
  let requestInFlight = false;
  let shareWriteInFlight = false;
  let updateTimer = null;
  let sharingSession = 0;

  function setStatus(message, isError = false) {
    status.textContent = message;
    status.classList.toggle("is-error", isError);
  }

  function locationErrorMessage(error) {
    if (error && error.code === 1) return "Location permission was denied. Allow access in browser settings to share your live location.";
    if (error && error.code === 3) return "The GPS request timed out. Check device location services and try again.";
    return "Could not read the device GPS. Check location services and try again.";
  }

  async function sendLocation(action, position = null) {
    const body = {
      action,
      delivery_id: deliveryId,
      csrf_token: csrfToken
    };
    if (position) {
      body.latitude = position.coords.latitude;
      body.longitude = position.coords.longitude;
      body.accuracy = position.coords.accuracy;
    }

    const response = await fetch(endpoint, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(body)
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || "Could not update rider location.");
    return data;
  }

  function updateFromGps(position, initial = false, session = sharingSession) {
    if (session !== sharingSession) {
      requestInFlight = false;
      return;
    }
    const { latitude, longitude, accuracy } = position.coords;
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
      || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
      requestInFlight = false;
      if (initial) {
        startButton.disabled = false;
        setStatus("The device returned an invalid GPS location. Try again.", true);
      } else {
        setStatus("The latest GPS fix is invalid. The last shared position will expire if it is not refreshed.", true);
      }
      return;
    }

    shareWriteInFlight = true;
    sendLocation("share", position).then(data => {
      if (session !== sharingSession) {
        if (!sharing) return sendLocation("stop").catch(() => {});
        return;
      }
      if (initial && !sharing) {
        sharing = true;
        startButton.hidden = true;
        stopButton.hidden = false;
        updateTimer = window.setInterval(captureAndShare, 15000);
      }
      const accuracyMessage = Number.isFinite(accuracy) ? ` GPS accuracy is about ±${Math.round(accuracy)} m.` : "";
      setStatus(`Sharing your location with this order's customer. Last GPS update: ${new Date().toLocaleTimeString()}.${accuracyMessage}`);
      window.dispatchEvent(new CustomEvent("eat2go:rider-location-updated", {
        detail: { latitude, longitude, accuracy, updatedAt: data.updated_at || "" }
      }));
    }).catch(error => {
      if (session === sharingSession) {
        if (initial) startButton.disabled = false;
        setStatus(error instanceof Error ? error.message : "Could not update rider location.", true);
      }
    }).finally(() => {
      requestInFlight = false;
      shareWriteInFlight = false;
    });
  }

  function captureAndShare(initial = false, session = sharingSession) {
    if (requestInFlight || (!sharing && !initial)) return;
    if (!window.isSecureContext || !navigator.geolocation) {
      startButton.disabled = false;
      setStatus("Live GPS requires a secure connection and a location-capable browser.", true);
      return;
    }

    requestInFlight = true;
    if (initial) startButton.disabled = true;
    navigator.geolocation.getCurrentPosition(
      position => updateFromGps(position, initial, session),
      error => {
        requestInFlight = false;
        if (session !== sharingSession) return;
        if (initial) startButton.disabled = false;
        setStatus(locationErrorMessage(error), true);
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
    );
  }

  startButton.addEventListener("click", () => {
    sharingSession += 1;
    setStatus("Requesting GPS permission. Your location is not shared until you allow it.");
    captureAndShare(true, sharingSession);
  });

  stopButton.addEventListener("click", async () => {
    sharingSession += 1;
    if (updateTimer !== null) {
      window.clearInterval(updateTimer);
      updateTimer = null;
    }
    sharing = false;
    stopButton.disabled = true;
    try {
      await sendLocation("stop");
      setStatus("Live location sharing stopped and the saved rider pin was cleared.");
      startButton.hidden = false;
      startButton.disabled = false;
      stopButton.hidden = true;
    } catch (error) {
      setStatus(`${error instanceof Error ? error.message : "Could not stop sharing."} The last pin will stop appearing to the customer within 60 seconds.`, true);
      startButton.hidden = false;
      startButton.disabled = false;
      stopButton.hidden = true;
    } finally {
      stopButton.disabled = false;
    }
  });

  window.addEventListener("pagehide", () => {
    const shouldStop = sharing || shareWriteInFlight;
    if (!shouldStop) return;
    sharingSession += 1;
    sharing = false;
    if (updateTimer !== null) window.clearInterval(updateTimer);
    const body = JSON.stringify({ action: "stop", delivery_id: deliveryId, csrf_token: csrfToken });
    if (navigator.sendBeacon) {
      navigator.sendBeacon(endpoint, new Blob([body], { type: "application/json" }));
    } else {
      fetch(endpoint, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body,
        keepalive: true
      }).catch(() => {});
    }
  });
})();
