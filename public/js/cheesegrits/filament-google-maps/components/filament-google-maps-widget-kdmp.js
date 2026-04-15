export default function filamentGoogleMapsWidget({
    apiKey,
    cachedData,
    config,
    mapEl,
}) {
    let map = null;
    let infoWindow = null;
    let markers = [];
    let clusterer = null;

    const defaultConfig = {
        center: { lat: 0, lng: 0 },
        zoom: 12,
        fit: true,
        controls: {},
        clustering: false,
        markerAction: null,
        // gmaps URL from backend (already includes libraries & key in most setups)
        gmaps: "",
    };

    function ensureScript(src) {
        return new Promise((resolve, reject) => {
            const existing = document.querySelector(`script[src="${src}"]`);
            if (existing) {
                existing.addEventListener("load", () => resolve());
                existing.addEventListener("error", reject);
                // If already loaded earlier:
                if (existing.dataset.loaded === "1") resolve();
                return;
            }

            const s = document.createElement("script");
            s.src = src;
            s.async = true;
            s.defer = true;
            s.addEventListener("load", () => {
                s.dataset.loaded = "1";
                resolve();
            });
            s.addEventListener("error", reject);
            document.head.appendChild(s);
        });
    }

    function ensureGoogleMaps(mergedConfig) {
        if (window.google?.maps) {
            return Promise.resolve();
        }

        // Prefer config.gmaps if provided by package helper.
        let baseUrl = mergedConfig.gmaps?.trim()
            ? mergedConfig.gmaps.trim()
            : `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&libraries=places,geometry,marker`;

        const cbName = `__kdmpGmapsCb_${Math.random().toString(36).slice(2)}`;
        // Reduce console warning: "loaded directly without loading=async"
        // Only add if not already present.
        if (!baseUrl.includes("loading=async")) {
            baseUrl = `${baseUrl}${baseUrl.includes("?") ? "&" : "?"}loading=async`;
        }

        const url = baseUrl.includes("callback=")
            ? baseUrl
            : `${baseUrl}${baseUrl.includes("?") ? "&" : "?"}callback=${cbName}`;

        return new Promise((resolve, reject) => {
            window[cbName] = () => {
                try {
                    resolve();
                } finally {
                    try {
                        delete window[cbName];
                    } catch {
                        window[cbName] = undefined;
                    }
                }
            };

            ensureScript(url).catch((e) => {
                reject(e);
            });
        });
    }

    async function ensureMarkerClustererIfNeeded(mergedConfig) {
        if (!mergedConfig.clustering) return;

        // UMD build exposes `markerClusterer.MarkerClusterer`
        if (window.markerClusterer?.MarkerClusterer) return;

        await ensureScript(
            "https://unpkg.com/@googlemaps/markerclusterer/dist/index.min.js",
        );
    }

    function clearMarkers() {
        for (const marker of markers) {
            // google.maps.Marker
            if (typeof marker?.setMap === "function") {
                marker.setMap(null);
                continue;
            }

            // google.maps.marker.AdvancedMarkerElement
            if ("map" in marker) {
                marker.map = null;
            }
        }
        markers = [];

        if (clusterer) {
            clusterer.clearMarkers();
            clusterer = null;
        }
    }

    function fitToBounds() {
        if (!map || markers.length === 0) return;

        const bounds = new google.maps.LatLngBounds();
        for (const marker of markers) {
            if (typeof marker?.getPosition === "function") {
                bounds.extend(marker.getPosition());
                continue;
            }

            if (marker?.position) {
                bounds.extend(marker.position);
            }
        }
        map.fitBounds(bounds);
    }

    function openInfoWindowForMarker(marker, location) {
        const html = location.popup ?? location.label ?? "";
        infoWindow.setContent(html);

        // AdvancedMarkerElement
        if (marker && "position" in marker && "map" in marker && !marker.getPosition) {
            infoWindow.open({ map, anchor: marker });
            return;
        }

        // Classic Marker
        infoWindow.open(map, marker);
    }

    function createMarkersFromData(data, mergedConfig) {
        clearMarkers();

        const AdvancedMarker =
            window.google?.maps?.marker?.AdvancedMarkerElement ?? null;

        for (const location of data ?? []) {
            if (!location?.location) continue;

            const title = location.label ?? "";
            const hasIcon = !!location.icon?.url;

            let marker = null;

            // Prefer AdvancedMarkerElement (removes deprecation warning).
            if (AdvancedMarker && !hasIcon) {
                marker = new AdvancedMarker({
                    map,
                    position: location.location,
                    title,
                });

                marker.addListener("gmp-click", () => {
                    openInfoWindowForMarker(marker, location);
                });
            } else {
                // Fallback to classic Marker when icon URL is used (keeps current behavior),
                // or when AdvancedMarkerElement isn't available.
                marker = new google.maps.Marker({
                    position: location.location,
                    title,
                    ...(hasIcon ? { icon: { url: location.icon.url } } : {}),
                });

                marker.addListener("click", () => {
                    openInfoWindowForMarker(marker, location);
                });

                marker.setMap(map);
            }

            markers.push(marker);
        }

        if (
            mergedConfig.clustering &&
            window.markerClusterer?.MarkerClusterer
        ) {
            clusterer = new window.markerClusterer.MarkerClusterer({
                map,
                markers,
            });
        }

        if (mergedConfig.fit) {
            fitToBounds();
        }
    }

    return {
        init: async function () {
            const mergedConfig = { ...defaultConfig, ...(config ?? {}) };

            mapEl = document.getElementById(mapEl) || mapEl;

            await ensureGoogleMaps(mergedConfig);
            await ensureMarkerClustererIfNeeded(mergedConfig);

            infoWindow = new google.maps.InfoWindow({
                content: "",
                // Penting: biar popup tidak terpotong pada map non-fullscreen.
                // Dengan auto-pan aktif, Google akan menggeser map agar InfoWindow selalu terlihat.
                disableAutoPan: false,
            });

            map = new google.maps.Map(mapEl, {
                center: mergedConfig.center,
                zoom: mergedConfig.zoom,
                ...(mergedConfig.controls ?? {}),
                ...(mergedConfig.mapConfig ?? {}),
            });

            createMarkersFromData(cachedData, mergedConfig);

            window.addEventListener(
                "filament-google-maps::widget/setMapCenter",
                (event) => {
                    const detail = event?.detail ?? {};
                    const lat = Number(detail.lat);
                    const lng = Number(detail.lng);
                    const zoom = detail.zoom;

                    if (Number.isFinite(lat) && Number.isFinite(lng)) {
                        map.panTo({ lat, lng });
                        if (Number.isFinite(Number(zoom))) {
                            map.setZoom(Number(zoom));
                        }
                    }
                },
            );
        },
    };
}
