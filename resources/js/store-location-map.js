import markerIconUrl from 'leaflet/dist/images/marker-icon.png';
import markerIconRetinaUrl from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadowUrl from 'leaflet/dist/images/marker-shadow.png';

const iranCenter = [32.4, 53.7];
const iranBounds = [[23.0, 43.0], [41.0, 65.0]];
const outsideIranMessage = 'موقعیت انتخاب‌شده خارج از محدوده ایران است. لطفاً محل فروشگاه را داخل ایران انتخاب کنید.';

function ringContains(lng, lat, ring) {
    let inside = false;
    for (let current = 0, previous = ring.length - 1; current < ring.length; previous = current++) {
        const [x1, y1] = ring[previous];
        const [x2, y2] = ring[current];
        const cross = ((lng - x1) * (y2 - y1)) - ((lat - y1) * (x2 - x1));
        if (Math.abs(cross) <= 1e-10
            && lng >= Math.min(x1, x2) - 1e-10 && lng <= Math.max(x1, x2) + 1e-10
            && lat >= Math.min(y1, y2) - 1e-10 && lat <= Math.max(y1, y2) + 1e-10) return 0;

        if (((y1 > lat) !== (y2 > lat)) && lng < ((x2 - x1) * (lat - y1) / (y2 - y1)) + x1) inside = !inside;
    }
    return inside ? 1 : -1;
}

function containsInGeometry(geometry, lat, lng) {
    const polygons = geometry.type === 'Polygon' ? [geometry.coordinates]
        : geometry.type === 'MultiPolygon' ? geometry.coordinates : [];
    for (const polygon of polygons) {
        const outer = ringContains(lng, lat, polygon[0]);
        if (outer === 0) return true;
        if (outer !== 1) continue;
        let inHole = false;
        for (const hole of polygon.slice(1)) {
            const result = ringContains(lng, lat, hole);
            if (result === 0) return true;
            if (result === 1) { inHole = true; break; }
        }
        if (!inHole) return true;
    }
    return false;
}

window.storeLocationMap = (options = {}) => ({
    options,
    editable: Boolean(options.editable),
    latitude: options.latitude === null || options.latitude === '' ? '' : String(options.latitude),
    longitude: options.longitude === null || options.longitude === '' ? '' : String(options.longitude),
    removeLocation: false,
    dialogOpen: false,
    pendingLatitude: null,
    pendingLongitude: null,
    pendingValid: false,
    resolvingLocation: false,
    locationResolutionMessage: '',
    locating: false,
    message: '',
    boundaryError: '',
    tileError: '',
    leaflet: null,
    map: null,
    marker: null,
    boundary: null,
    boundaryLayer: null,
    tileLayer: null,
    citySelect: null,
    cityChangeHandler: null,

    get hasLocation() { return this.latitude !== '' && this.longitude !== ''; },
    get coordinateLabel() {
        return this.pendingLatitude === null ? '' : `${Number(this.pendingLatitude).toFixed(7)}, ${Number(this.pendingLongitude).toFixed(7)}`;
    },

    init() {
        if (this.editable) {
            this.citySelect = this.$root.closest('form')?.querySelector('select[name="city_id"]') || null;
            this.cityChangeHandler = () => {
                if (!this.map || !this.dialogOpen) return;
                const coordinates = this.selectedCityCoordinates();
                if (coordinates) this.focusCandidate(coordinates[0], coordinates[1]);
            };
            this.citySelect?.addEventListener('change', this.cityChangeHandler);
        }
    },

    destroy() {
        this.citySelect?.removeEventListener('change', this.cityChangeHandler);
        this.map?.remove();
        this.map = null;
    },

    async open() {
        this.message = '';
        this.boundaryError = '';
        this.tileError = '';
        this.locationResolutionMessage = '';
        const start = this.initialCoordinates();
        this.pendingLatitude = start[0];
        this.pendingLongitude = start[1];
        this.pendingValid = false;
        this.$refs.dialog.showModal();
        this.dialogOpen = true;
        await this.$nextTick();
        try {
            await this.initializeMap();
            this.map.invalidateSize({ pan: false });
            this.focusCandidate(this.pendingLatitude, this.pendingLongitude);
        } catch {
            this.boundaryError = 'بارگذاری نقشه یا مرز ایران ناموفق بود. آدرس دستی شما محفوظ است؛ لطفاً بعداً دوباره تلاش کنید.';
            this.pendingValid = false;
        }
    },

    initialCoordinates() {
        if (this.hasLocation) return [Number(this.latitude), Number(this.longitude)];
        const city = this.selectedCityCoordinates();
        if (city) return city;
        const province = this.$root.closest('form')?.querySelector('select[name="province_id"] option:checked');
        const lat = Number(province?.dataset.latitude);
        const lng = Number(province?.dataset.longitude);
        if (Number.isFinite(lat) && Number.isFinite(lng) && lat && lng) return [lat, lng];
        return iranCenter;
    },

    selectedCityCoordinates() {
        const option = this.citySelect?.selectedOptions?.[0];
        const lat = Number(option?.dataset.latitude);
        const lng = Number(option?.dataset.longitude);
        return Number.isFinite(lat) && Number.isFinite(lng) && lat && lng ? [lat, lng] : null;
    },

    async initializeMap() {
        if (!this.leaflet) {
            const [{ default: L }] = await Promise.all([
                import('leaflet'),
                import('leaflet/dist/leaflet.css'),
            ]);
            L.Icon.Default.mergeOptions({
                iconUrl: markerIconUrl,
                iconRetinaUrl: markerIconRetinaUrl,
                shadowUrl: markerShadowUrl,
            });
            this.leaflet = L;
        }
        if (!this.boundary) {
            try {
                const response = await fetch(this.options.boundaryUrl, { credentials: 'same-origin', cache: 'force-cache' });
                if (!response.ok) throw new Error('boundary_fetch_failed');
                const document = await response.json();
                this.boundary = document.features?.map(feature => feature.geometry).filter(Boolean) || [];
                if (!this.boundary.length || !this.boundary.some(geometry => ['Polygon', 'MultiPolygon'].includes(geometry.type))) throw new Error('boundary_invalid');
            } catch {
                this.boundaryError = 'دادهٔ مرز ایران در دسترس نیست؛ تأیید موقعیت غیرفعال است.';
                this.boundary = [];
            }
        }

        const L = this.leaflet;
        if (!this.map) {
            this.map = L.map(this.$refs.map, {
                zoomControl: false,
                minZoom: 4,
                maxZoom: 18,
                maxBounds: L.latLngBounds(iranBounds),
                maxBoundsViscosity: 0.9,
                attributionControl: true,
                tap: true,
            });
            L.control.zoom({ position: 'topright' }).addTo(this.map);
            this.tileLayer = L.tileLayer(this.options.tileUrl, {
                maxZoom: 19,
                noWrap: true,
                updateWhenIdle: true,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap contributors</a>',
            }).addTo(this.map);
            this.tileLayer.on('tileerror', () => {
                this.tileError = 'سرویس نقشه موقتاً در دسترس نیست. آدرس دستی شما محفوظ است.';
            });
            this.map.on('click', event => {
                if (this.editable) this.focusCandidate(event.latlng.lat, event.latlng.lng);
            });
            this.map.setView(iranCenter, 5);
        }

        if (this.boundary.length && !this.boundaryLayer) {
            this.boundaryLayer = L.geoJSON({ type: 'FeatureCollection', features: this.boundary.map(geometry => ({ type: 'Feature', properties: {}, geometry })) }, {
                style: { color: '#e11d48', weight: 2, fillColor: '#e11d48', fillOpacity: 0.06 },
            }).addTo(this.map);
        }
        if (this.pendingLatitude !== null && !this.marker) {
            this.marker = L.marker([this.pendingLatitude, this.pendingLongitude], { draggable: this.editable }).addTo(this.map);
            this.marker.on('dragend', () => {
                const point = this.marker.getLatLng();
                this.focusCandidate(point.lat, point.lng, false);
            });
        }
    },

    isInsideIran(lat, lng) {
        return this.boundary.length > 0 && this.boundary.some(geometry => containsInGeometry(geometry, lat, lng));
    },

    focusCandidate(lat, lng, moveMarker = true) {
        this.pendingLatitude = Number(lat);
        this.pendingLongitude = Number(lng);
        this.pendingValid = Number.isFinite(this.pendingLatitude) && Number.isFinite(this.pendingLongitude)
            && this.pendingLatitude >= -90 && this.pendingLatitude <= 90
            && this.pendingLongitude >= -180 && this.pendingLongitude <= 180
            && this.isInsideIran(this.pendingLatitude, this.pendingLongitude);
        this.message = this.boundary.length === 0
            ? 'دادهٔ مرز ایران برای بررسی در دسترس نیست؛ تأیید موقعیت غیرفعال است.'
            : this.pendingValid
                ? 'موقعیت داخل ایران است و قابل تأیید می‌باشد.'
                : outsideIranMessage;
        if (moveMarker && this.marker) this.marker.setLatLng([this.pendingLatitude, this.pendingLongitude]);
        if (this.map) this.map.panTo([this.pendingLatitude, this.pendingLongitude], { animate: false });
    },

    locate() {
        if (!navigator.geolocation) {
            this.message = 'مرورگر شما از دریافت موقعیت پشتیبانی نمی‌کند. می‌توانید محل را دستی انتخاب کنید.';
            return;
        }
        this.locating = true;
        this.message = 'در حال دریافت موقعیت فعلی…';
        navigator.geolocation.getCurrentPosition(position => {
            this.locating = false;
            this.focusCandidate(position.coords.latitude, position.coords.longitude);
        }, error => {
            this.locating = false;
            this.message = error.code === error.PERMISSION_DENIED
                ? 'اجازهٔ موقعیت مکانی داده نشد. انتخاب دستی همچنان امکان‌پذیر است.'
                : error.code === error.TIMEOUT
                    ? 'دریافت موقعیت زمان‌بر شد. دوباره تلاش کنید یا محل را دستی انتخاب کنید.'
                    : 'دریافت موقعیت ناموفق بود. می‌توانید محل را دستی انتخاب کنید.';
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    },

    async confirm() {
        if (!this.editable || !this.pendingValid || this.resolvingLocation) return;
        this.latitude = Number(this.pendingLatitude).toFixed(7);
        this.longitude = Number(this.pendingLongitude).toFixed(7);
        this.removeLocation = false;
        this.resolvingLocation = true;

        try {
            const response = await fetch(`${this.options.reverseUrl}?latitude=${encodeURIComponent(this.latitude)}&longitude=${encodeURIComponent(this.longitude)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('location_not_resolved');
            const location = await response.json();
            const locationRoot = this.$root.closest('form')?.querySelector('[x-data^="storefrontLocation"]');
            if (!locationRoot) throw new Error('location_fields_unavailable');

            const fieldsUpdated = await new Promise(resolve => {
                const timeout = window.setTimeout(() => resolve(false), 12000);
                locationRoot.dispatchEvent(new CustomEvent('storefront:map-location-selected', {
                    detail: {
                        provinceId: location.province_id,
                        cityId: location.city_id,
                        complete: (result) => {
                            window.clearTimeout(timeout);
                            resolve(result);
                        },
                    },
                }));
            });
            this.locationResolutionMessage = fieldsUpdated
                ? `نزدیک‌ترین تطبیق: استان ${location.province_name}، شهر ${location.city_name} (${location.distance_km} کیلومتر تا مرکز شهر). فیلدها قابل ویرایش‌اند.`
                : 'موقعیت روی نقشه ثبت شد، اما فیلد استان و شهر به‌روزرسانی نشد. آن‌ها را دستی انتخاب کنید.';
        } catch {
            this.locationResolutionMessage = 'موقعیت روی نقشه ثبت شد، اما تطبیق استان و شهر در دسترس نبود. استان و شهر را دستی انتخاب یا ویرایش کنید.';
        } finally {
            this.resolvingLocation = false;
            this.$refs.dialog.close();
        }
    },

    clear() {
        this.latitude = '';
        this.longitude = '';
        this.removeLocation = true;
        this.message = '';
    },

    cancel() {
        if (this.$refs.dialog.open) this.$refs.dialog.close();
    },
});
