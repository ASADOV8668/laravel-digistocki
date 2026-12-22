window.matchCityOptions = (cities, query) => {
    const normalize = (text) => String(text).trim().replace(/[يى]/g, 'ی').replace(/ك/g, 'ک')
        .replace(/آ/g, 'ا').replace(/[\s\u200c]+/g, '');
    const term = normalize(query);

    return term ? cities.filter((city) => normalize(city.name).includes(term)) : cities;
};

window.storefrontLocation = (citiesEndpoint, initialProvinceId = '', initialCityId = '') => ({
    citiesEndpoint,
    provinceId: initialProvinceId || '',
    cityId: initialCityId || '',
    cities: [],
    citiesLoading: false,
    citiesController: null,
    mapLocationHandler: null,

    init() {
        if (this.provinceId) this.loadCities(false);
        this.mapLocationHandler = (event) => this.applyMapLocation(event);
        this.$root.addEventListener('storefront:map-location-selected', this.mapLocationHandler);
    },

    destroy() {
        this.citiesController?.abort();
        this.$root.removeEventListener('storefront:map-location-selected', this.mapLocationHandler);
    },

    async applyMapLocation(event) {
        const provinceId = String(event.detail?.provinceId || '');
        const cityId = String(event.detail?.cityId || '');
        if (!provinceId || !cityId) {
            event.detail?.complete?.(false);
            return;
        }

        this.provinceId = provinceId;
        this.cityId = '';
        await this.loadCities(false);
        const cityExistsInProvince = this.cities.some((city) => String(city.id) === cityId);
        if (cityExistsInProvince) this.cityId = cityId;
        event.detail?.complete?.(cityExistsInProvince);
    },

    async loadCities(resetCity = true) {
        this.citiesController?.abort();
        this.citiesController = null;
        if (resetCity) this.cityId = '';
        this.cities = [];

        if (!this.provinceId) {
            this.citiesLoading = false;
            return;
        }

        const controller = new AbortController();
        this.citiesController = controller;
        this.citiesLoading = true;
        try {
            const response = await fetch(`${this.citiesEndpoint}/${this.provinceId}/cities`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('City request failed');
            this.cities = await response.json();
        } catch (error) {
            if (error.name !== 'AbortError') this.cities = [];
        } finally {
            if (this.citiesController === controller) {
                this.citiesController = null;
                this.citiesLoading = false;
            }
        }
    },
});
