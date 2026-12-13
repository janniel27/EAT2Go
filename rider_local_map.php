<?php
if (!isset($riderMapDeliveryId) || (int)$riderMapDeliveryId < 1) {
    return;
}
$customerPinLatitude = $riderMapCustomerLatitude ?? null;
$customerPinLongitude = $riderMapCustomerLongitude ?? null;
$customerPinValid = $customerPinLatitude !== null && $customerPinLongitude !== null
    && is_numeric($customerPinLatitude) && is_numeric($customerPinLongitude)
    && is_finite((float)$customerPinLatitude) && is_finite((float)$customerPinLongitude)
    && (float)$customerPinLatitude >= -90 && (float)$customerPinLatitude <= 90
    && (float)$customerPinLongitude >= -180 && (float)$customerPinLongitude <= 180;
$storePinLatitude = $riderMapStoreLatitude ?? null;
$storePinLongitude = $riderMapStoreLongitude ?? null;
$storePinValid = $storePinLatitude !== null && $storePinLongitude !== null
    && is_numeric($storePinLatitude) && is_numeric($storePinLongitude)
    && is_finite((float)$storePinLatitude) && is_finite((float)$storePinLongitude)
    && (float)$storePinLatitude >= -90 && (float)$storePinLatitude <= 90
    && (float)$storePinLongitude >= -180 && (float)$storePinLongitude <= 180;
$liveRiderLatitude = $riderMapLiveLatitude ?? null;
$liveRiderLongitude = $riderMapLiveLongitude ?? null;
$liveRiderValid = $liveRiderLatitude !== null && $liveRiderLongitude !== null
    && is_numeric($liveRiderLatitude) && is_numeric($liveRiderLongitude)
    && is_finite((float)$liveRiderLatitude) && is_finite((float)$liveRiderLongitude)
    && (float)$liveRiderLatitude >= -90 && (float)$liveRiderLatitude <= 90
    && (float)$liveRiderLongitude >= -180 && (float)$liveRiderLongitude <= 180;
?>
<section class="rider-local-map" data-street-map data-delivery-id="<?= (int)$riderMapDeliveryId ?>"
    data-customer-latitude="<?= $customerPinValid ? e((string)$customerPinLatitude) : '' ?>"
    data-customer-longitude="<?= $customerPinValid ? e((string)$customerPinLongitude) : '' ?>"
    data-store-latitude="<?= $storePinValid ? e((string)$storePinLatitude) : '' ?>"
    data-store-longitude="<?= $storePinValid ? e((string)$storePinLongitude) : '' ?>"
    data-rider-latitude="<?= $liveRiderValid ? e((string)$liveRiderLatitude) : '' ?>"
    data-rider-longitude="<?= $liveRiderValid ? e((string)$liveRiderLongitude) : '' ?>"
    data-rider-accuracy="<?= $liveRiderValid && is_numeric($riderMapLiveAccuracy ?? null) ? e((string)$riderMapLiveAccuracy) : '' ?>"
    data-rider-updated-at="<?= $liveRiderValid ? e((string)($riderMapLiveUpdatedAt ?? '')) : '' ?>"
    aria-label="Delivery map">
    <div class="rider-local-map-header">
        <div>
            <strong>Delivery street map</strong>
            <p class="small-muted mb-0">Customer pin appears when shared. Precise route pins are sent to the public OSRM demo; map tiles reveal the displayed area.</p>
        </div>
        <div class="rider-local-map-actions">
            <a class="dash-action-outline" href="dashboard.php?view=deliveries#current-delivery">Refresh map</a>
            <button class="dash-action-outline" type="button" data-street-map-fit>Fit pins</button>
            <button class="dash-action-outline" type="button" data-street-map-locate>Locate me</button>
        </div>
    </div>
    <div class="rider-local-map-canvas" data-street-map-canvas role="region" aria-label="Interactive street map with delivery locations" tabindex="0"></div>
    <a class="customer-directions-link" data-street-map-directions href="#" target="_blank" rel="noopener noreferrer" hidden>Navigate to customer</a>
    <div class="rider-local-map-legend" aria-label="Map markers">
        <span><i class="rider-map-dot rider-map-dot--store" aria-hidden="true"></i>Store</span>
        <span><i class="rider-map-dot rider-map-dot--customer" aria-hidden="true"></i>Customer</span>
        <span><i class="rider-map-dot rider-map-dot--rider" aria-hidden="true"></i>Rider</span>
        <span><i class="rider-map-dot rider-map-dot--pickup" aria-hidden="true"></i>Pickup GPS</span>
    </div>
    <p class="small-muted mb-0 rider-route-status" data-street-map-result role="status" aria-live="polite">Loading road route… The delivery address is not geocoded; a customer marker appears only when a GPS pin was shared.</p>
</section>
