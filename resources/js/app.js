import { cameraListing, installCameraListingLinks } from './camera-listing';
import './bootstrap';
import 'flowbite';
import { initTooltips } from 'flowbite';

import Alpine from 'alpinejs';
import './listing-attribute-repeater';
import './listing-title';
import './location-components';
import './persian-digits';
import './file-upload-validation';
import './store-license-date-wheel';
import './storefront-form';
import './store-location-map';
import './profile-current-password';

const publicDrawer = document.getElementById('public-sidebar');
if (publicDrawer) {
    const publicDrawerToggle = document.querySelector('[data-public-drawer-toggle]');
    let publicDrawerBackdrop = null;
    let previousBodyOverflow = '';
    const closePublicDrawer = ({ restoreFocus = false } = {}) => {
        if (restoreFocus && publicDrawer.contains(document.activeElement)) {
            publicDrawerToggle?.focus({ preventScroll: true });
        }
        publicDrawer.dataset.open = 'false';
        publicDrawer.setAttribute('aria-hidden', 'true');
        publicDrawer.removeAttribute('aria-modal');
        publicDrawerBackdrop?.remove();
        publicDrawerBackdrop = null;
        document.body.style.overflow = previousBodyOverflow;
        publicDrawer.style.visibility = '';
        publicDrawerToggle?.setAttribute('aria-expanded', 'false');
    };
    const openPublicDrawer = () => {
        previousBodyOverflow = document.body.style.overflow;
        publicDrawer.style.visibility = 'visible';
        publicDrawer.dataset.open = 'true';
        publicDrawer.setAttribute('aria-hidden', 'false');
        publicDrawer.setAttribute('aria-modal', 'true');
        publicDrawerToggle?.setAttribute('aria-expanded', 'true');
        publicDrawerBackdrop = document.createElement('button');
        publicDrawerBackdrop.type = 'button';
        publicDrawerBackdrop.setAttribute('aria-label', 'بستن منو');
        publicDrawerBackdrop.dataset.publicDrawerBackdrop = '';
        publicDrawerBackdrop.className = 'fixed inset-0 z-40 cursor-default bg-slate-950/40';
        document.body.append(publicDrawerBackdrop);
        document.body.style.overflow = 'hidden';
        publicDrawer.focus({ preventScroll: true });
    };
    const resetPublicDrawer = () => closePublicDrawer();

    // Reset drawer state on loads, navigation away, and BFCache restores.
    resetPublicDrawer();
    window.addEventListener('pageshow', resetPublicDrawer);
    window.addEventListener('pagehide', resetPublicDrawer);

    // Keep close, backdrop, and navigation state changes in one drawer controller.
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        if (target.closest('[data-public-drawer-toggle]')) {
            if (publicDrawer.dataset.open === 'true') closePublicDrawer();
            else openPublicDrawer();
            return;
        }

        const isDrawerClose = target.closest('[data-public-drawer-close]');
        const isDrawerBackdrop = target.closest('[data-public-drawer-backdrop]');
        if (isDrawerClose || isDrawerBackdrop) {
            closePublicDrawer({ restoreFocus: true });
            return;
        }

        const link = target.closest('a[href]');
        if (!link || !publicDrawer.contains(link) || link.target === '_blank' || event.defaultPrevented) return;

        const destination = new URL(link.href, window.location.href);
        if (destination.origin !== window.location.origin || (destination.hash && destination.pathname === window.location.pathname)) return;

        closePublicDrawer({ restoreFocus: true });
    }, true);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && publicDrawer.dataset.open === 'true') {
            closePublicDrawer({ restoreFocus: true });
        }
    });

    const syncPublicDrawerToggle = () => {
        publicDrawerToggle?.setAttribute('aria-expanded', String(publicDrawer.dataset.open === 'true'));
    };
    syncPublicDrawerToggle();
    new MutationObserver(syncPublicDrawerToggle).observe(publicDrawer, {
        attributes: true,
        attributeFilter: ['data-open'],
    });
}

const priceListPublisherDialog = document.getElementById('price-list-publisher-modal');
if (priceListPublisherDialog instanceof HTMLDialogElement) {
    let priceListPublisherTrigger = null;
    const priceListText = priceListPublisherDialog.querySelector('[data-price-list-text]');

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const openButton = target.closest('[data-price-list-open]');
        if (openButton) {
            priceListPublisherTrigger = openButton;
            priceListPublisherDialog.showModal();
            requestAnimationFrame(() => priceListText?.focus({ preventScroll: true }));
            return;
        }

        if (target.closest('[data-price-list-close]')) {
            priceListPublisherDialog.close();
        }
    });

    priceListPublisherDialog.addEventListener('click', (event) => {
        if (event.target === priceListPublisherDialog) priceListPublisherDialog.close();
    });
    priceListPublisherDialog.addEventListener('close', () => {
        priceListPublisherTrigger?.focus({ preventScroll: true });
        priceListPublisherTrigger = null;
    });
}

// Keep the drawer invisible until its initial closed state has been restored.
document.documentElement.classList.remove('drawer-pending');

window.Alpine = Alpine;
window.passwordVisibility = () => ({
    visible: false,
    toggle() {
        const input = this.$refs.passwordInput;
        const focused = document.activeElement === input;
        const selection = focused ? [input.selectionStart, input.selectionEnd] : null;
        const scroll = [window.scrollX, window.scrollY];
        this.visible = !this.visible;
        this.$nextTick(() => {
            if (focused) {
                if (document.activeElement !== input) input.focus({ preventScroll: true });
                if (selection?.[0] !== null && selection?.[1] !== null) {
                    input.setSelectionRange(...selection);
                }
            }
            if (window.scrollX !== scroll[0] || window.scrollY !== scroll[1]) {
                window.scrollTo({ left: scroll[0], top: scroll[1], behavior: 'instant' });
            }
        });
    },
});
const compareStorageKey = 'digistocki-listing-comparison';
Alpine.store('listingCompare', {
    ids: [],
    init() {
        try {
            const saved = JSON.parse(localStorage.getItem(compareStorageKey) || '[]');
            this.ids = Array.isArray(saved)
                ? [...new Set(saved.filter(id => Number.isSafeInteger(id) && id > 0))].slice(0, 3)
                : [];
        } catch {
            this.ids = [];
        }
    },
    toggle(id) {
        if (this.ids.includes(id)) {
            this.ids = this.ids.filter(selected => selected !== id);
        } else if (this.ids.length < 3) {
            this.ids = [...this.ids, id];
        }
        this.save();
    },
    clear() {
        this.ids = [];
        this.save();
    },
    save() {
        try { localStorage.setItem(compareStorageKey, JSON.stringify(this.ids)); } catch { /* Storage may be unavailable. */ }
    },
    url(base) {
        const url = new URL(base, window.location.origin);
        this.ids.forEach(id => url.searchParams.append('compare[]', id));
        return url.href;
    },
});
window.__DIGISTOCKI_PUBLIC_ASSET_VERSION__ = '2026-11-10-media-picker-v2';
window.refreshFlowbiteTooltips = () => initTooltips();

const publicThemeCookie = 'public_theme';
const publicThemeMaxAge = 60 * 60 * 24 * 365;

const readPublicTheme = () => document.cookie.match(new RegExp(`(?:^|;\\s*)${publicThemeCookie}=([^;]+)`))?.[1] === 'dark' ? 'dark' : 'light';

const syncPublicThemeControls = () => {
    const theme = readPublicTheme();
    const isDark = theme === 'dark';
    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.dataset.theme = theme;
    document.querySelectorAll('[data-theme-toggle]').forEach((toggle) => {
        toggle.setAttribute('aria-pressed', String(isDark));
        toggle.setAttribute('aria-label', isDark ? 'فعال‌کردن حالت روز' : 'فعال‌کردن حالت شب');
        toggle.querySelector('[data-theme-icon-light]')?.classList.toggle('hidden', isDark);
        toggle.querySelector('[data-theme-icon-dark]')?.classList.toggle('hidden', !isDark);
        const label = toggle.querySelector('[data-theme-label]');
        if (label) label.textContent = isDark ? 'حالت روز' : 'حالت شب';
    });
};

window.setPublicTheme = (theme) => {
    const nextTheme = theme === 'dark' ? 'dark' : 'light';
    document.cookie = `${publicThemeCookie}=${nextTheme}; Max-Age=${publicThemeMaxAge}; Path=/; SameSite=Lax`;
    syncPublicThemeControls();
};

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-theme-toggle]');
    if (!toggle) return;
    window.setPublicTheme(readPublicTheme() === 'dark' ? 'light' : 'dark');
});

document.addEventListener('DOMContentLoaded', syncPublicThemeControls);

const initListingCarouselGestures = () => {
    document.querySelectorAll('[data-listing-carousel]').forEach((carousel) => {
        if (carousel.dataset.gestureReady === 'true') return;

        const currentSlideIndex = () => {
            const items = [...carousel.querySelectorAll('[data-carousel-item]')];
            const active = items.findIndex((item) => item.classList.contains('translate-x-0'));
            if (active >= 0) return active;
            return Math.max(0, items.findIndex((item) => item.dataset.carouselItem === 'active'));
        };

        const slideTo = (position) => {
            const indicator = carousel.querySelector(`[data-carousel-slide-to="${position}"]`);
            if (indicator) {
                indicator.click();
                return true;
            }

            const instance = window.FlowbiteInstances?.getInstance('Carousel', carousel.id);
            if (instance && Number.isInteger(position)) {
                instance.slideTo(position);
                return true;
            }

            return false;
        };

        const move = (direction) => {
            const total = carousel.querySelectorAll('[data-carousel-item]').length;
            if (total < 2) return false;
            const current = currentSlideIndex();
            const next = (current + direction + total) % total;
            return slideTo(next);
        };

        carousel.querySelectorAll('[data-gallery-thumbnail]').forEach((thumbnail) => {
            thumbnail.addEventListener('click', () => {
                const position = Number(thumbnail.dataset.carouselSlideTo);
                carousel.querySelectorAll('[data-gallery-thumbnail]').forEach((item) => item.classList.remove('border-primary'));
                if (Number.isInteger(position)) thumbnail.classList.add('border-primary');
            });
        });

        let startX = 0;
        let startY = 0;
        let moved = false;

        carousel.addEventListener('touchstart', (event) => {
            const touch = event.changedTouches[0];
            startX = touch.clientX;
            startY = touch.clientY;
            moved = false;
        }, { passive: true });

        carousel.addEventListener('touchmove', (event) => {
            const touch = event.changedTouches[0];
            moved = Math.abs(touch.clientX - startX) > 10 || Math.abs(touch.clientY - startY) > 10;
        }, { passive: true });

        carousel.addEventListener('touchend', (event) => {
            const touch = event.changedTouches[0];
            const deltaX = touch.clientX - startX;
            const deltaY = touch.clientY - startY;
            if (Math.abs(deltaX) < 45 || Math.abs(deltaX) <= Math.abs(deltaY)) return;

            if (!move(deltaX > 0 ? -1 : 1)) return;
            carousel.dataset.ignoreClick = 'true';
            window.setTimeout(() => delete carousel.dataset.ignoreClick, 350);
        }, { passive: true });

        carousel.addEventListener('click', (event) => {
            if (carousel.dataset.ignoreClick !== 'true') return;
            event.preventDefault();
            event.stopPropagation();
            delete carousel.dataset.ignoreClick;
        }, true);

        carousel.dataset.gestureReady = 'true';
    });

    document.querySelectorAll('[data-carousel-open-index]').forEach((trigger) => {
        if (trigger.dataset.carouselSyncReady === 'true') return;
        trigger.addEventListener('click', () => {
            const position = Number(trigger.dataset.carouselOpenIndex);
            const fullscreen = document.querySelector('#listing-gallery-fullscreen-carousel');
            const indicator = fullscreen?.querySelector(`[data-carousel-slide-to="${position}"]`);
            if (indicator && Number.isInteger(position)) indicator.click();
        });
        trigger.dataset.carouselSyncReady = 'true';
    });
};

window.addEventListener('load', initListingCarouselGestures);

window.searchSuggest = (endpoint) => ({
    endpoint,
    query: '',
    suggestions: [],
    loading: false,
    open: false,
    requestController: null,

    cancelRequest() {
        this.requestController?.abort();
        this.requestController = null;
    },

    async search() {
        const query = this.query.trim();

        if (query.length < 2) {
            this.cancelRequest();
            this.suggestions = [];
            this.loading = false;
            this.open = false;
            return;
        }

        this.cancelRequest();
        const controller = new AbortController();
        this.requestController = controller;
        this.loading = true;
        this.open = true;

        try {
            const response = await fetch(`${this.endpoint}?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });

            if (!response.ok) throw new Error('Search request failed');
            this.suggestions = await response.json();
        } catch (error) {
            if (error.name !== 'AbortError') this.suggestions = [];
        } finally {
            if (this.requestController === controller) {
                this.requestController = null;
                this.loading = false;
            }
        }
    },
});

const initOtpAutofill = () => {
    document.querySelectorAll('[data-otp-autofill]').forEach((input) => {
        if (input.dataset.otpAutofillReady === 'true') return;
        input.dataset.otpAutofillReady = 'true';
        input.setAttribute('autocomplete', 'one-time-code');

        if (!('OTPCredential' in window) || !navigator.credentials?.get) return;
        const controller = new AbortController();
        input.closest('form')?.addEventListener('submit', () => controller.abort(), { once: true });
        navigator.credentials.get({ otp: { transport: ['sms'] }, signal: controller.signal })
            .then((credential) => {
                if (credential?.code) {
                    input.value = credential.code;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                }
            })
            .catch(() => {});
    });
};

const initOtpResendCountdown = () => {
    document.querySelectorAll('[data-otp-resend]').forEach((button) => {
        if (button.dataset.otpResendReady === 'true') return;
        button.dataset.otpResendReady = 'true';
        let remaining = Number(button.dataset.resendSeconds || 60);
        const label = button.querySelector('[data-resend-countdown]');
        button.disabled = true;
        const tick = () => {
            if (remaining <= 0) {
                button.disabled = false;
                if (label) label.textContent = '';
                return;
            }
            if (label) label.textContent = ` (${remaining} ثانیه)`;
            remaining -= 1;
            window.setTimeout(tick, 1000);
        };
        tick();
    });
};

window.addEventListener('DOMContentLoaded', () => {
    initOtpAutofill();
    initOtpResendCountdown();

    const bottomNavigation = document.getElementById('public-bottom-navigation');
    if (bottomNavigation && !bottomNavigation.dataset.adaptiveReady) {
        bottomNavigation.dataset.adaptiveReady = 'true';
        let lastScrollY = window.scrollY;
        let accumulated = 0;
        let frame = null;
        const updateNavigation = () => {
            frame = null;
            const currentY = window.scrollY;
            const delta = currentY - lastScrollY;
            lastScrollY = currentY;
            if (currentY <= 4) {
                accumulated = 0;
                bottomNavigation.classList.remove('is-collapsed');
                return;
            }
            if (Math.sign(delta) !== Math.sign(accumulated) && Math.abs(delta) > 0) accumulated = 0;
            accumulated += delta;
            if (Math.abs(accumulated) >= 18) {
                bottomNavigation.classList.toggle('is-collapsed', accumulated > 0);
                accumulated = 0;
            }
        };
        window.addEventListener('scroll', () => {
            if (frame === null) frame = requestAnimationFrame(updateNavigation);
        }, { passive: true });
    }
});

window.homeSearch = (citiesEndpoint, suggestionsEndpoint, attributesEndpoint = '/listings/models', initialLocation = {}, initialProvinces = [], popularCities = [], catalogSearch = true, suggestionMode = 'catalog', smartSearch = false, searchWizardEnabled = true) => ({
    pendingListingSort: '',
    sortMenuOpen: false,
    listingSortValue: 'newest',
    listingNearCityValue: 0,
    listingNearCityLabel: '',
    citiesEndpoint,
    suggestionsEndpoint,
    attributesEndpoint,
    catalogSearch,
    suggestionMode,
    smartSearch,
    searchWizardEnabled,
    locationSearchEndpoint: '/locations/search',
    provinceId: initialLocation?.province_id ? String(initialLocation.province_id) : '',
    cityId: initialLocation?.city_ids?.[0] ? String(initialLocation.city_ids[0]) : '',
    cityIds: (initialLocation?.city_ids || []).map(String),
    cities: [],
    provinces: initialProvinces || [],
    popularCities: popularCities || [],
    citiesLoading: false,
    locationLabel: initialLocation?.label || 'همه ایران',
    locationModalOpen: false,
    locationStep: 'provinces',
    locationError: '',
    locationSnapshot: null,
    locationSearchQuery: '',
    locationSearchResults: { provinces: [], cities: [] },
    locationSearchLoading: false,
    locationSearchTimer: null,
    locationSearchController: null,
    query: '',
    searchQuery: '',
    selectedBrandId: '',
    selectedModelId: '',
    selectedModelLabel: '',
    modelSelectionSnapshot: null,
    suggestions: { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [], items: [], correction: null },
    dynamicFacets: [],
    facetContext: null,
    featureSearch: null,
    attributes: [],
    filters: {},
    attributesLoading: false,
    attributesController: null,
    quickStep: 'storage',
    quickStageIndex: 0,
    loading: false,
    open: false,
    searchMode: false,
    queryDirection: 'rtl',
    keyboardIndex: -1,
    recentSearches: [],
    recentSearchStorageKey: '',
    searchTimer: null,
    requestController: null,
    citiesController: null,

    init() {
        this.$watch('locationModalOpen', (open) => document.body.classList.toggle('overflow-hidden', open));
        this.recentSearchStorageKey = `digistocki-recent-searches-${this.suggestionMode || 'catalog'}`;
        this.loadRecentSearches();
        this.restorePersistedLocation();
        if (this.provinceId) this.loadCities(false);
    },

    restorePersistedLocation() {
        if (this.provinceId || this.cityIds.length) return;
        try {
            const raw = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('digistocki_location='))?.split('=').slice(1).join('=') || '');
            const saved = raw ? JSON.parse(raw) : null;
            if (!saved || !saved.province_id) return;
            this.provinceId = String(saved.province_id);
            this.cityIds = (saved.city_ids || []).map(String);
            this.cityId = this.cityIds[0] || '';
        } catch (_) {
            // Ignore malformed client-side state; the server remains authoritative.
        }
    },

    loadRecentSearches() {
        try {
            const stored = JSON.parse(window.localStorage.getItem(this.recentSearchStorageKey) || '[]');
            this.recentSearches = Array.isArray(stored) ? stored.filter((item) => {
                if (!item?.label || !item?.params) return false;

                const query = new URLSearchParams(item.params).get('q')?.trim();
                const label = String(item.label).replace(/\s+/gu, ' ').trim().toLocaleLowerCase('fa');

                return Boolean(query) && !['جستجو در', 'جستجو در دیجی استوکی'].includes(label);
            }).slice(0, 10) : [];
        } catch {
            this.recentSearches = [];
        }
    },

    openSearchMode(refocus = true) {
        if (!this.query.trim()) this.loadRecentSearches();
        this.searchMode = true;
        this.open = true;
        if (refocus) this.refocusSearchInput();
    },

    searchInput() {
        return this.$root?.querySelector('input[type="search"]');
    },

    refocusSearchInput() {
        this.$nextTick(() => {
            const input = this.searchInput();
            if (!input) return;

            input.focus({ preventScroll: true });
            try {
                const position = input.value.length;
                input.setSelectionRange(position, position);
            } catch {
                // Some input modes do not expose a selection range.
            }
        });
    },

    normalizedSearchValue(value) {
        return this.normalizeHighlightTerm(value)
            .replace(/[·|]/gu, ' ')
            .replace(/\s+/gu, ' ')
            .trim();
    },

    queryContainsSelectedModel(query = this.query) {
        const model = this.normalizedSearchValue(this.selectedModelLabel);
        const value = this.normalizedSearchValue(query);

        return Boolean(model && (value === model || value.startsWith(`${model} `)));
    },

    queryAfterSelectedModel() {
        const model = this.normalizedSearchValue(this.selectedModelLabel);
        let value = this.normalizedSearchValue(this.query);
        if (model && value.startsWith(model)) value = value.slice(model.length).trim();

        this.quickAttributes().forEach((attribute) => {
            const selected = this.filters?.[attribute.id];
            const values = Array.isArray(selected) ? selected : [selected];
            values.filter((item) => item !== null && item !== undefined && item !== '').forEach((item) => {
                const normalized = this.normalizedSearchValue(item);
                if (!normalized) return;
                const escaped = normalized.replace(/[.*+?^${}()|[\]\\]/gu, '\\$&');
                value = value.replace(new RegExp(`(?:^|\\s)${escaped}(?=\\s|$)`, 'iu'), ' ').replace(/\s+/gu, ' ').trim();
            });
        });

        return value;
    },

    attributeAliases(attribute) {
        const aliases = {
            color: ['رنگ', 'color', 'colors'],
            storage: ['حافظه', 'حافظه داخلی', 'memory', 'storage'],
            part_number: ['پارت نامبر', 'پارت‌نامبر', 'part number', 'part_number', 'region'],
            registered: ['رجیستر', 'رجیستری', 'وضعیت رجیستری', 'registered'],
            registration_status: ['رجیستر', 'رجیستری', 'وضعیت رجیستری', 'registration status'],
        };
        const base = [attribute?.name, attribute?.slug, ...(aliases[attribute?.slug] || [])];

        return [...new Set(base.map((item) => this.normalizedSearchValue(item)).filter(Boolean))];
    },

    independentAttributeSuggestions() {
        if (!this.smartSearch || !this.selectedModelId || !this.queryContainsSelectedModel()) return [];

        const queryTail = this.queryAfterSelectedModel();
        if (!queryTail) return [];

        return this.quickAttributes().flatMap((attribute) => {
            const aliases = this.attributeAliases(attribute);
            const hasAttributeIntent = aliases.some((alias) => queryTail === alias || queryTail.includes(`${alias} `) || queryTail.includes(` ${alias}`));
            let optionNeedle = queryTail;
            aliases.forEach((alias) => { optionNeedle = optionNeedle.replace(alias, ' '); });
            optionNeedle = optionNeedle.replace(/\s+/gu, ' ').trim();

            const options = this.attributeOptions(attribute).map((value) => String(value)).filter(Boolean);
            const matchedOptions = options.filter((option) => {
                const normalized = this.normalizedSearchValue(option);
                if (!normalized) return false;
                if (!optionNeedle) return hasAttributeIntent;
                return normalized.includes(optionNeedle) || optionNeedle.includes(normalized)
                    || optionNeedle.split(' ').some((part) => part.length >= 2 && normalized.includes(part));
            });

            if (!hasAttributeIntent && !matchedOptions.length) return [];

            const values = hasAttributeIntent && !optionNeedle ? options : matchedOptions;
            return values.slice(0, 8).map((value) => ({
                id: `${attribute.id}-${value}`,
                attribute,
                value,
                label: this.quickDisplayQuery(attribute, value),
            }));
        }).filter((suggestion) => {
            const selected = this.filters?.[suggestion.attribute.id];
            const selectedValues = Array.isArray(selected) ? selected : [selected];
            return !selectedValues.some((value) => this.normalizedSearchValue(value) === this.normalizedSearchValue(suggestion.value));
        }).slice(0, 8);
    },

    reconcileSelectedFiltersWithQuery() {
        if (!this.selectedModelId || !this.queryContainsSelectedModel()) return;

        const query = this.normalizedSearchValue(this.query);
        Object.entries(this.filters || {}).forEach(([attributeId, selected]) => {
            const values = Array.isArray(selected) ? selected : [selected];
            const remainsInQuery = values.some((value) => {
                const normalized = this.normalizedSearchValue(value);
                return normalized && query.includes(normalized);
            });
            if (!remainsInQuery) delete this.filters[attributeId];
        });
        this.syncQuickStage();
    },

    appendSearchToken(value) {
        const token = String(value || '').trim();
        if (!token) return;

        const current = String(this.query || '').trim();
        const normalizedCurrent = this.normalizedSearchValue(current);
        const normalizedToken = this.normalizedSearchValue(token);
        const alreadyPresent = normalizedCurrent === normalizedToken
            || normalizedCurrent.endsWith(` ${normalizedToken}`)
            || normalizedCurrent.includes(` ${normalizedToken} `);

        this.query = alreadyPresent ? current : [current, token].filter(Boolean).join(' ');
        this.searchQuery = this.query;
        this.updateQueryDirection(this.query);
        this.searchMode = true;
        this.open = true;
        this.resetKeyboardSelection();
        this.search();
        this.refocusSearchInput();
    },

    submitCurrentSearch() {
        const form = this.$root?.querySelector('form');
        if (!form) return;

        this.searchQuery = this.query.trim();
        this.persistRecentSearch(this.searchQuery, form);
        this.open = false;
        this.searchMode = false;
        form.requestSubmit();
    },

    closeSearchOverlay() {
        this.searchMode = false;
        this.open = false;
        this.resetKeyboardSelection();
    },

    resetKeyboardSelection() {
        this.keyboardIndex = -1;
        this.syncKeyboardHighlight();
    },

    keyboardSuggestionOptions() {
        return [...(this.$root?.querySelectorAll('.search-suggestion-row > button:first-child') || [])]
            .filter((element) => element.getClientRects().length > 0 && !element.disabled);
    },

    syncKeyboardHighlight() {
        const options = this.keyboardSuggestionOptions();
        options.forEach((element, index) => {
            element.classList.toggle('search-keyboard-active', index === this.keyboardIndex);
            element.setAttribute('aria-selected', index === this.keyboardIndex ? 'true' : 'false');
        });
    },

    moveSuggestion(direction) {
        const options = this.keyboardSuggestionOptions();
        if (!options.length) return;
        this.keyboardIndex = (this.keyboardIndex + direction + options.length) % options.length;
        this.syncKeyboardHighlight();
        options[this.keyboardIndex]?.scrollIntoView({ block: 'nearest' });
    },

    activateHighlightedSuggestion() {
        const options = this.keyboardSuggestionOptions();
        if (!options.length) {
            this.submitCurrentSearch();
            return;
        }
        const index = this.keyboardIndex < 0 ? 0 : this.keyboardIndex;
        options[index]?.click();
    },

    updateQueryDirection(value = this.query) {
        const firstStrongCharacter = String(value || '').match(/[A-Za-z\u0600-\u06FF]/)?.[0] || '';
        this.queryDirection = /[A-Za-z]/.test(firstStrongCharacter) ? 'ltr' : 'rtl';
    },

    escapeHtml(value) {
        return String(value ?? '').replace(/[&<>'"]/g, (character) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;',
        }[character]));
    },

    normalizeHighlightTerm(value) {
        return String(value || '')
            .replace(/[۰-۹]/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit))
            .replace(/[يى]/g, 'ی').replace(/ك/g, 'ک')
            .replace(/[\u200c\u200d]/g, ' ')
            .replace(/\s+/g, ' ').trim().toLocaleLowerCase('fa');
    },

    highlightSuggestion(value) {
        const text = this.escapeHtml(value);
        const sourceTerms = [this.query, this.suggestions?.correction]
            .filter((term) => String(term || '').trim().length >= 2)
            .flatMap((term) => {
                const normalized = this.normalizeHighlightTerm(term);
                const separated = normalized
                    .replace(/([a-z\u0600-\u06ff])(\d)/gi, '$1 $2')
                    .replace(/(\d)([a-z\u0600-\u06ff])/gi, '$1 $2');
                return [normalized, separated];
            });
        const patterns = [...new Set(sourceTerms)]
            .map((term) => term.split(/[\s\-_]+/u).filter(Boolean).map((part) => part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('[\\s\\-_]*'))
            .filter(Boolean)
            .sort((a, b) => b.length - a.length);

        if (!patterns.length) return text;

        return text.replace(new RegExp(`(${patterns.join('|')})`, 'giu'), '<mark class="rounded bg-primary/15 px-0.5 text-primary">$1</mark>');
    },

    formatSuggestionCount(count) {
        const value = Number(count);
        return Number.isFinite(value) && value > 0 ? `${value.toLocaleString('fa-IR')} آگهی` : '';
    },

    applyCorrection() {
        const correction = String(this.suggestions?.correction || '').trim();
        if (!correction) return;
        this.query = correction;
        this.searchQuery = correction;
        this.selectedBrandId = '';
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.filters = {};
        this.updateQueryDirection(correction);
        this.search();
    },

    persistRecentSearch(label = this.query, form = null) {
        const searchForm = form || this.$root?.querySelector('form');
        if (!searchForm || !String(label || '').trim()) return;

        const params = new URLSearchParams(new FormData(searchForm)).toString();
        const entry = { label: String(label).trim(), params, createdAt: Date.now() };
        this.recentSearches = [entry, ...this.recentSearches.filter((item) => item.params !== params)].slice(0, 10);
        try {
            window.localStorage.setItem(this.recentSearchStorageKey, JSON.stringify(this.recentSearches));
        } catch {
            // Recent searches remain available for the current page session.
        }
    },

    clearRecentSearches() {
        this.recentSearches = [];
        try { window.localStorage.removeItem(this.recentSearchStorageKey); } catch { /* no-op */ }
    },

    selectRecentSearch(recent) {
        const form = this.$root.querySelector('form');
        if (!form || !recent?.params) return;
        this.closeSearchOverlay();
        window.location.assign(`${form.action}?${recent.params}`);
    },

    async continueRecentSearch(recent) {
        if (!recent?.params) return;
        const params = new URLSearchParams(recent.params);
        this.query = params.get('q') || recent.label || '';
        this.searchQuery = this.query;
        this.updateQueryDirection(this.query);
        this.selectedBrandId = params.get('brand_id') || '';
        this.selectedModelId = params.get('phone_model_id') || '';
        this.selectedModelLabel = this.selectedModelId ? this.query.split(' · ')[0] : '';
        this.filters = {};
        params.forEach((value, key) => {
            const match = key.match(/^filters\[(\d+)\]$/);
            if (match) this.filters[match[1]] = value;
        });
        this.open = true;
        this.searchMode = true;
        if (this.selectedModelId) {
            await this.loadAttributes();
            const nextStage = this.quickAttributes().findIndex((attribute) => {
                const value = this.filters[attribute.id];
                return value === undefined || value === null || value === '';
            });
            this.quickStageIndex = nextStage >= 0 ? nextStage : this.quickAttributes().length;
            this.syncQuickStage();
        } else {
            this.search();
        }
        this.refocusSearchInput();
    },

    normalizeLocationText(value) {
        return String(value || '')
            .replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/ۀ/g, 'ه')
            .replace(/[\u200c\u200d]/g, ' ').replace(/\s+/g, ' ')
            .trim().toLocaleLowerCase('fa');
    },

    matchCityOptions(options, query) {
        const needle = this.normalizeLocationText(query);
        if (!needle) return options || [];
        return (options || []).filter((city) => this.normalizeLocationText(city.name).includes(needle));
    },

    refreshLocationLabel() {
        const selected = this.cities.filter((city) => this.cityIds.includes(String(city.id)));
        if (this.cityIds.length === 1 && selected[0]) this.locationLabel = selected[0].name;
        else if (this.cityIds.length > 1) this.locationLabel = `${this.cityIds.length} شهر`;
        else if (this.provinceId) this.locationLabel = this.provinces.find((province) => String(province.id) === String(this.provinceId))?.name || 'همه شهرهای استان';
        else this.locationLabel = 'همه ایران';
    },

    selectedLocationText() {
        const province = this.provinces.find((item) => String(item.id) === String(this.provinceId));
        if (!province) return 'همه ایران';
        const selectedCities = this.cities
            .filter((city) => this.cityIds.includes(String(city.id)))
            .map((city) => city.name);
        if (selectedCities.length) return `${province.name} — ${selectedCities.join('، ')}`;
        if (this.cityIds.length) return `${province.name} — ${this.cityIds.length} شهر انتخاب‌شده`;
        return `${province.name} — همه شهرهای استان`;
    },

    selectedLocationCities() {
        return this.cities.filter((city) => this.cityIds.includes(String(city.id)));
    },

    scrollLocationSelection(direction) {
        this.$refs.locationSelectionScroller?.scrollBy({ left: direction * 180, behavior: 'smooth' });
    },


    persistLocation() {
        const payload = JSON.stringify({ province_id: this.provinceId || null, city_ids: this.cityIds });
        document.cookie = `digistocki_location=${encodeURIComponent(payload)}; Max-Age=31536000; Path=/; SameSite=Lax`;
        window.localStorage.setItem('digistocki_location', payload);
    },

    async loadCities(reset = true) {
        this.citiesController?.abort();
        this.citiesController = null;
        if (reset) {
            this.cityId = '';
            this.cityIds = [];
        }
        this.cities = [];
        this.locationLabel = this.provinceId ? 'همه شهرهای استان' : 'همه ایران';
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
            this.refreshLocationLabel();
        } catch (error) {
            if (error.name !== 'AbortError') this.cities = [];
        } finally {
            if (this.citiesController === controller) {
                this.citiesController = null;
                this.citiesLoading = false;
            }
        }
    },

    toggleCity(cityId) {
        const id = String(cityId);
        this.cityIds = this.cityIds.includes(id)
            ? this.cityIds.filter((item) => item !== id)
            : [...this.cityIds, id];
        this.cityId = this.cityIds[0] || '';
        this.refreshLocationLabel();
    },

    toggleAllProvinceCities() {
        if (!this.cities.length) return;
        const allSelected = this.cities.every((city) => this.cityIds.includes(String(city.id)));
        this.cityIds = allSelected ? [] : this.cities.map((city) => String(city.id));
        this.cityId = this.cityIds[0] || '';
        this.refreshLocationLabel();
    },

    selectProvince(provinceId) {
        this.provinceId = String(provinceId);
        this.locationStep = 'cities';
        this.$nextTick(() => { if (this.$refs.locationScroll) this.$refs.locationScroll.scrollTop = 0; });
        this.loadCities(true);
    },

    selectCity(city) {
        const id = String(city.id);
        this.provinceId = String(city.province_id);
        if (!this.cities.some((item) => String(item.id) === id)) this.cities = [city, ...this.cities];
        this.cityIds = [id];
        this.cityId = id;
        this.refreshLocationLabel();
    },

    selectAllIran() {
        this.provinceId = '';
        this.cityId = '';
        this.cityIds = [];
        this.cities = [];
        this.locationStep = 'provinces';
        this.refreshLocationLabel();
    },

    goBackToProvinces() {
        this.locationStep = 'provinces';
        this.locationSearchQuery = '';
        this.locationSearchResults = { provinces: [], cities: [] };
        this.$nextTick(() => { if (this.$refs.locationScroll) this.$refs.locationScroll.scrollTop = 0; });
    },

    openLocationPicker() {
        this.locationSnapshot = { provinceId: this.provinceId, cityId: this.cityId, cityIds: [...this.cityIds], label: this.locationLabel, cities: [...this.cities] };
        this.locationModalOpen = true;
        // Always start from the database-backed province list. Cities are shown
        // only after the user explicitly selects a province in this opening.
        this.locationStep = 'provinces';
        this.locationError = '';
        this.locationSearchQuery = '';
        this.locationSearchResults = { provinces: [], cities: [] };
        this.$nextTick(() => { if (this.$refs.locationScroll) this.$refs.locationScroll.scrollTop = 0; });
    },

    closeLocationPicker(restore = true) {
        if (restore) this.pendingListingSort = '';
        if (restore && this.locationSnapshot) {
            this.provinceId = this.locationSnapshot.provinceId;
            this.cityId = this.locationSnapshot.cityId;
            this.cityIds = [...this.locationSnapshot.cityIds];
            this.locationLabel = this.locationSnapshot.label;
            this.cities = [...this.locationSnapshot.cities];
        }
        this.locationModalOpen = false;
        this.locationError = '';
        this.locationSnapshot = null;
    },

    chooseListingSort(sort) {
        if (sort === 'nearest' && !this.listingNearCityValue) {
            this.pendingListingSort = 'nearest';
            this.openLocationPicker();
            return;
        }
        const url = new URL(window.location.href);
        url.searchParams.delete('page');
        url.searchParams.delete('near_city_id');
        url.searchParams.set('sort', sort);
        if (sort === 'nearest') url.searchParams.set('near_city_id', this.listingNearCityValue);
        window.location.assign(url.toString());
    },

    confirmLocation() {
        if (this.pendingListingSort === 'nearest' && this.cityIds.length !== 1) {
            this.locationError = 'برای مرتب‌سازی نزدیک‌ترین، دقیقاً یک شهر مبنا انتخاب کنید.';
            return;
        }
        if (this.pendingListingSort === 'nearest') {
            const referenceCity = this.cityIds[0];
            this.closeLocationPicker();
            const url = new URL(window.location.href);
            url.searchParams.delete('page');
            url.searchParams.set('sort', 'nearest');
            url.searchParams.set('near_city_id', referenceCity);
            window.location.assign(url.toString());
            return;
        }
        this.persistLocation();
        this.closeLocationPicker(false);
        const url = new URL(window.location.href);
        url.searchParams.delete('page');
        if (url.searchParams.get('sort') === 'nearest' && !url.searchParams.get('near_city_id') && !this.cityIds.length) url.searchParams.delete('sort');
        url.searchParams.delete('province_id');
        url.searchParams.delete('city_id');
        url.searchParams.delete('city_ids[]');
        if (this.provinceId) url.searchParams.set('province_id', this.provinceId);
        this.cityIds.forEach((cityId) => url.searchParams.append('city_ids[]', cityId));
        window.location.assign(url.toString());
    },

    clearLocation() {
        this.selectAllIran();
        this.confirmLocation();
    },

    searchLocations() {
        clearTimeout(this.locationSearchTimer);
        this.locationSearchTimer = setTimeout(() => this.fetchLocationResults(), 180);
    },

    async fetchLocationResults() {
        const query = this.locationSearchQuery.trim();
        if (query.length < 2) {
            this.locationSearchController?.abort();
            this.locationSearchResults = { provinces: [], cities: [] };
            this.locationSearchLoading = false;
            return;
        }
        this.locationSearchController?.abort();
        const controller = new AbortController();
        this.locationSearchController = controller;
        this.locationSearchLoading = true;
        try {
            const response = await fetch(`${this.locationSearchEndpoint}?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Location search failed');
            this.locationSearchResults = await response.json();
        } catch (error) {
            if (error.name !== 'AbortError') this.locationSearchResults = { provinces: [], cities: [] };
        } finally {
            if (this.locationSearchController === controller) {
                this.locationSearchController = null;
                this.locationSearchLoading = false;
            }
        }
    },

    useLocation() {
        if (!navigator.geolocation) {
            window.dispatchEvent(new CustomEvent('show-notification', { detail: { tone: 'error', title: 'مکان‌یابی در دسترس نیست', message: 'مرورگر شما از مکان‌یابی پشتیبانی نمی‌کند.' } }));
            return;
        }

        if (!window.isSecureContext) {
            this.locationError = 'مکان‌یابی فقط در HTTPS یا localhost فعال می‌شود.';
            window.dispatchEvent(new CustomEvent('show-notification', { detail: { tone: 'error', title: 'اتصال امن لازم است', message: this.locationError } }));
            return;
        }

        this.locationLoading = true;
        this.locationError = '';
        navigator.geolocation.getCurrentPosition(async (position) => {
            try {
                const params = new URLSearchParams({ latitude: position.coords.latitude, longitude: position.coords.longitude });
                const response = await fetch(`/locations/reverse?${params}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const location = await response.json();
                if (!response.ok || !location.city_id) throw new Error('Location not found');
                this.provinceId = String(location.province_id || '');
                await this.loadCities();
                this.cityIds = [String(location.city_id)];
                this.cityId = String(location.city_id);
                this.locationLabel = location.city_name || 'موقعیت شما';
                this.confirmLocation();
            } catch {
                this.locationError = 'موقعیت پیدا نشد؛ استان و شهر یا چند شهر را دستی انتخاب کنید.';
                window.dispatchEvent(new CustomEvent('show-notification', { detail: { tone: 'error', title: 'موقعیت پیدا نشد', message: 'استان و شهر را به‌صورت دستی انتخاب کنید.' } }));
            } finally {
                this.locationLoading = false;
            }
        }, (error) => {
            this.locationLoading = false;
            this.locationError = error?.code === 1
                ? 'اجازه مکان‌یابی داده نشد. اگر قبلاً آن را رد کرده‌اید، از قفل کنار آدرس سایت اجازه Location را روی Allow بگذارید و دوباره تلاش کنید.'
                : error?.code === 3
                    ? 'دریافت موقعیت بیش از حد طول کشید؛ دوباره تلاش کنید یا محدوده را دستی انتخاب کنید.'
                    : 'موقعیت شما دریافت نشد؛ دوباره تلاش کنید یا محدوده را دستی انتخاب کنید.';
            window.dispatchEvent(new CustomEvent('show-notification', { detail: { tone: 'error', title: 'مکان‌یابی انجام نشد', message: this.locationError } }));
        }, { enableHighAccuracy: false, timeout: 15000, maximumAge: 0 });
    },

    search() {
        clearTimeout(this.searchTimer);
        this.resetKeyboardSelection();
        const query = this.query.trim();
        if (query !== this.searchQuery) {
            // Invalidate immediately, including during the debounce interval.
            this.requestController?.abort();
            this.requestController = null;
            this.loading = false;
            this.suggestions = this.catalogSearch
                ? { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [], correction: null }
                : { items: [], correction: null };
            this.dynamicFacets = [];
        }
        this.facetContext = null;
        this.featureSearch = null;
        this.searchQuery = query;
        this.updateQueryDirection(query);

        if (!this.catalogSearch) {
            if (query.length < 2) {
                this.requestController?.abort();
                this.requestController = null;
                this.loading = false;
                this.suggestions = { items: [] };
                this.open = this.searchMode;
                return;
            }

            this.searchTimer = setTimeout(() => this.fetchSuggestions(query), 250);
            return;
        }

        const keepsSelectedModel = this.smartSearch && this.queryContainsSelectedModel(query);
        if (keepsSelectedModel) {
            this.reconcileSelectedFiltersWithQuery();
            this.open = true;
            this.searchMode = true;
            this.syncQuickStage();
            if (query.length >= 2) this.searchTimer = setTimeout(() => this.fetchSuggestions(query), 250);
            return;
        }

        this.selectedBrandId = '';
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.attributes = [];
        this.filters = {};
        this.dynamicFacets = [];
        this.facetContext = null;
        this.featureSearch = null;
        this.quickStep = 'storage';
        this.quickStageIndex = 0;

        if (query.length < 2) {
            this.requestController?.abort();
            this.requestController = null;
            this.loading = false;
            this.suggestions = { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [] };
            this.dynamicFacets = [];
            this.facetContext = null;
            this.featureSearch = null;
            this.open = this.searchMode;
            return;
        }

        this.searchTimer = setTimeout(() => this.fetchSuggestions(query), 250);
    },

    async fetchSuggestions(query) {
        this.requestController?.abort();
        const controller = new AbortController();
        this.requestController = controller;
        this.loading = true;
        this.open = true;

        try {
            const params = new URLSearchParams({ q: query });
            if (this.catalogSearch && this.selectedModelId) params.set('model_id', this.selectedModelId);
            const suggestionUrl = new URL(this.suggestionsEndpoint, window.location.origin);
            params.forEach((value, key) => suggestionUrl.searchParams.set(key, value));
            const response = await fetch(suggestionUrl.toString(), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Search request failed');
            const payload = await response.json();
            if (this.requestController !== controller || this.query.trim() !== query) return;
            this.dynamicFacets = Array.isArray(payload.facets) ? payload.facets : [];
            this.facetContext = this.dynamicFacets.length ? (payload.facetContext || null) : null;
            this.featureSearch = this.catalogSearch && payload.featureSearch && Number(payload.featureSearch.count) > 0
                ? payload.featureSearch
                : null;
            if (this.catalogSearch) {
                const unique = (items) => [...new Map((Array.isArray(items) ? items : []).map((item) => [item.id, item])).values()];
                const family = payload.family || null;
                this.suggestions = {
                    family,
                    families: family ? [family] : [],
                    familySeries: family ? unique(payload.series) : [],
                    brands: unique(payload.brands),
                    series: [],
                    attributes: unique(payload.attributes),
                    models: unique(payload.models),
                    correction: payload.correction || null,
                };
            } else {
                const unique = [...new Map((Array.isArray(payload.suggestions) ? payload.suggestions : []).map((item) => [item.id, item])).values()];
                this.suggestions = { items: unique, correction: payload.correction || null };
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.dynamicFacets = [];
                this.facetContext = null;
                this.featureSearch = null;
                this.suggestions = this.catalogSearch ? { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [], correction: null } : { items: [], correction: null };
            }
        } finally {
            if (this.requestController === controller) {
                this.requestController = null;
                this.loading = false;
            }
        }
    },

    fillSuggestion(suggestion) {
        clearTimeout(this.searchTimer);
        this.requestController?.abort();
        this.requestController = null;
        this.loading = false;
        this.query = suggestion.label || '';
        this.searchQuery = this.query;
        this.updateQueryDirection(this.query);
        this.suggestions = this.catalogSearch ? { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [] } : { items: [] };
        this.dynamicFacets = [];
        this.facetContext = null;
        this.featureSearch = null;
        this.open = false;
    },

    continueSuggestion(suggestion) {
        this.appendSearchToken(suggestion?.label || '');
        this.searchMode = true;
        this.open = true;
        this.search();
        this.refocusSearchInput();
    },

    facetSearchQuery(value) {
        const current = String(this.query || '').trim();
        const token = String(value || '').trim();
        const normalizedCurrent = this.normalizedSearchValue(current);
        const normalizedToken = this.normalizedSearchValue(token);
        const present = normalizedToken && (normalizedCurrent === normalizedToken
            || normalizedCurrent.endsWith(` ${normalizedToken}`)
            || normalizedCurrent.includes(` ${normalizedToken} `));

        return present ? current : [current, token].filter(Boolean).join(' ');
    },

    continueFacetSearch(value) {
        this.appendSearchToken(value);
    },

    completeFacetSearch(value) {
        this.query = this.facetSearchQuery(value);
        this.searchQuery = this.query;
        this.updateQueryDirection(this.query);
        this.submitCurrentSearch();
    },

    continueFeatureModelSearch(model) {
        this.appendSearchToken(model?.search_term || model?.label || '');
    },

    completeFeatureModelSearch(model) {
        this.query = this.facetSearchQuery(model?.search_term || model?.label || '');
        this.searchQuery = this.query;
        this.updateQueryDirection(this.query);
        this.$nextTick(() => this.submitCurrentSearch());
    },

    completeFeatureSearch() {
        this.searchQuery = this.query.trim();
        this.submitCurrentSearch();
    },

    async completeCatalogSuggestion(suggestion) {
        if (!this.catalogSearch) {
            this.fillSuggestion(suggestion);
            return;
        }

        const type = suggestion?.type || (suggestion?.brand_id ? 'model' : '');

        if (type === 'family') {
            this.selectFamily(suggestion);
            this.refocusSearchInput();
            return;
        }

        if (type === 'series') {
            const selection = this.selectSeries(suggestion);
            this.refocusSearchInput();
            await selection;
            return;
        }

        if (type === 'brand') {
            const selection = this.selectBrand(suggestion);
            this.refocusSearchInput();
            await selection;
            return;
        }

        if (type === 'model') {
            const selection = this.selectModel(suggestion);
            this.refocusSearchInput();
            await selection;
            return;
        }

        if (suggestion?.type === 'attribute' && suggestion.attribute) {
            this.selectQuickAttribute(suggestion.attribute, suggestion.value ?? '');
            this.refocusSearchInput();
        }
    },

    continueFreeAttributeSuggestion(suggestion) {
        if (!suggestion?.attribute) return;
        this.selectQuickAttribute(suggestion.attribute, suggestion.value ?? '');
        this.searchMode = true;
        this.open = true;
        this.refocusSearchInput();
    },

    completeCatalogSearch(suggestion) {
        if (!this.catalogSearch) {
            this.selectSuggestion(suggestion);
            return;
        }

        clearTimeout(this.searchTimer);
        this.requestController?.abort();
        this.requestController = null;
        this.loading = false;
        this.suggestions = { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [] };

        const type = suggestion?.type || (suggestion?.brand_id ? 'model' : '');

        if (type === 'brand') {
            this.selectedBrandId = suggestion.id;
            this.selectedModelId = '';
            this.selectedModelLabel = '';
            this.attributes = [];
            this.filters = {};
            this.query = suggestion.label || '';
        } else if (type === 'family') {
            this.selectedBrandId = suggestion.brand_id || suggestion.id || '';
            this.selectedModelId = '';
            this.selectedModelLabel = '';
            this.query = suggestion.label || 'iPhone';
        } else if (type === 'model') {
            this.selectedBrandId = suggestion.brand_id || '';
            this.selectedModelId = suggestion.id || '';
            this.selectedModelLabel = suggestion.label || '';
            this.query = suggestion.search_term || suggestion.label || '';
        } else if (type === 'attribute') {
            if (suggestion.attribute) {
                this.filters[suggestion.attribute.id] = suggestion.value ?? '';
                this.query = this.buildQuickQuery();
            } else {
                this.query = suggestion.label || this.query;
            }
        }

        this.searchQuery = this.query;
        const form = this.$root.querySelector('form');
        this.updateQueryDirection(this.query);
        this.$nextTick(() => {
            this.persistRecentSearch(this.query, form);
            this.open = false;
            this.searchMode = false;
            form?.requestSubmit();
        });
    },

    completeSelectedModelSearch() {
        if (!this.selectedModelId) return;

        this.completeCatalogSearch({
            type: 'model',
            id: this.selectedModelId,
            brand_id: this.selectedBrandId,
            label: this.selectedModelLabel || this.query.trim(),
            search_term: this.query.trim() || this.selectedModelLabel,
        });
    },

    completeCatalogAttribute(attribute, value) {
        this.completeCatalogSearch({ type: 'attribute', attribute, value });
    },

    selectSuggestion(suggestion) {
        this.fillSuggestion(suggestion);
        const form = this.$root.querySelector('form');
        this.$nextTick(() => {
            this.persistRecentSearch(this.query, form);
            form?.requestSubmit();
        });
    },

    async selectBrand(brand) {
        this.selectedBrandId = brand.id;
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.attributes = [];
        this.filters = {};
        this.quickStep = 'storage';
        this.quickStageIndex = 0;
        this.query = brand.label;
        this.searchQuery = brand.label;
        this.updateQueryDirection(this.query);
        this.loading = true;
        this.open = true;
        try {
            const response = await fetch(`${this.attributesEndpoint}?brand_id=${encodeURIComponent(brand.id)}&active_only=1`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error('Model request failed');
        this.suggestions = { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: await response.json() };
        } catch {
            this.suggestions = { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [] };
        } finally {
            this.loading = false;
        }
    },

    selectFamily(family) {
        this.selectedBrandId = family.brand_id || family.id || '';
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.attributes = [];
        this.filters = {};
        this.quickStep = 'storage';
        this.quickStageIndex = 0;
        this.query = family.label || 'iPhone';
        this.searchQuery = this.query;
        this.updateQueryDirection(this.query);
        this.suggestions = {
            family: null,
            families: [],
            familySeries: [],
            brands: [],
            series: this.suggestions.familySeries || [],
            attributes: [],
            models: [],
        };
        this.keyboardIndex = -1;
        this.open = true;
        this.searchMode = true;
    },

    async selectSeries(series) {
        this.selectedBrandId = series.brand_id || this.selectedBrandId;
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.attributes = [];
        this.filters = {};
        this.quickStep = 'storage';
        this.quickStageIndex = 0;
        this.query = series.label || '';
        this.searchQuery = this.query;
        this.updateQueryDirection(this.query);
        this.loading = true;
        this.open = true;
        this.searchMode = true;
        this.suggestions = { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [] };
        this.resetKeyboardSelection();
        try {
            const params = new URLSearchParams({
                brand_id: String(this.selectedBrandId || ''),
                series_id: String(series.id || ''),
                active_only: '1',
            });
            const response = await fetch(`${this.attributesEndpoint}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error('Series model request failed');
            this.suggestions = { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: await response.json() };
        } catch {
            this.suggestions = { family: null, families: [], familySeries: [], brands: [], series: [], attributes: [], models: [] };
        } finally {
            this.loading = false;
        }
    },

    async selectModel(model) {
        this.modelSelectionSnapshot = {
            query: this.query,
            searchQuery: this.searchQuery,
            selectedBrandId: this.selectedBrandId,
            selectedModelId: this.selectedModelId,
            selectedModelLabel: this.selectedModelLabel,
            suggestions: this.suggestions,
            dynamicFacets: this.dynamicFacets,
            facetContext: this.facetContext,
            featureSearch: this.featureSearch,
            attributes: this.attributes,
            filters: this.filters,
        };
        this.selectedBrandId = model.brand_id;
        this.selectedModelId = model.id;
        this.selectedModelLabel = model.label;
        this.query = model.search_term || model.label;
        this.searchQuery = this.query;
        this.updateQueryDirection(this.query);
        this.filters = {};
        this.quickStep = 'storage';
        this.quickStageIndex = 0;
        this.open = true;
        await this.loadAttributes();
        if (this.selectedModelId === model.id) this.fetchSuggestions(this.query);
    },

    async loadAttributes() {
        this.attributesController?.abort();

        if (!this.selectedModelId) {
            this.attributes = [];
            return;
        }

        const controller = new AbortController();
        this.attributesController = controller;
        this.attributesLoading = true;
        const params = new URLSearchParams({ active_only: '1' });
        Object.entries(this.filters || {}).forEach(([attributeId, value]) => {
            if (Array.isArray(value)) value.forEach((item) => item && params.append(`filters[${attributeId}][]`, item));
            else if (value !== null && value !== '') params.set(`filters[${attributeId}]`, value);
        });

        try {
            const attributesPath = this.smartSearch ? 'smart-search-attributes' : 'attributes';
            const response = await fetch(`${this.attributesEndpoint}/${this.selectedModelId}/${attributesPath}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Attribute request failed');
            this.attributes = await response.json();
            this.syncQuickStage();
        } catch (error) {
            if (error.name !== 'AbortError') this.attributes = [];
        } finally {
            if (this.attributesController === controller) {
                this.attributesController = null;
                this.attributesLoading = false;
            }
        }
    },

    attributeOptions(attribute) {
        if (this.smartSearch && Array.isArray(attribute.options) && attribute.options.length) {
            return attribute.options;
        }

        return Array.isArray(attribute.values)
            ? attribute.values
            : (Array.isArray(attribute.options) ? attribute.options : []);
    },

    quickAttributes() {
        return this.attributes.filter((attribute) => Array.isArray(attribute.options) && attribute.options.length);
    },

    currentQuickAttribute() {
        return this.quickAttributes()[this.quickStageIndex] || null;
    },

    syncQuickStage() {
        const stages = this.quickAttributes();
        if (!stages.length) {
            this.quickStep = 'done';
            this.quickStageIndex = 0;
            return;
        }

        this.quickStageIndex = Math.min(this.quickStageIndex, stages.length);
        this.quickStep = this.quickStageIndex >= stages.length ? 'done' : (stages[this.quickStageIndex].slug || `stage-${this.quickStageIndex}`);
    },

    quickAttribute(slug) {
        return this.attributes.find((attribute) => attribute.slug === slug);
    },

    quickOptions(slug) {
        const attribute = this.quickAttribute(slug);
        return attribute ? this.attributeOptions(attribute) : [];
    },

    quickOptionsForAttribute(attribute) {
        return attribute ? this.attributeOptions(attribute) : [];
    },

    quickOptionLabel(attribute, value) {
        return String(value);
    },

    quickDisplayQuery(attribute = null, value = null) {
        const parts = [this.selectedModelLabel];
        this.quickAttributes().forEach((stage) => {
            let stageValue = this.filters[stage.id];
            if (attribute && String(stage.id) === String(attribute.id)) stageValue = value;
            if (stageValue !== undefined && stageValue !== null && stageValue !== '') {
                parts.push(Array.isArray(stageValue) ? stageValue.join(' ') : String(stageValue));
            }
        });

        return parts.filter(Boolean).join(' ');
    },

    hasQuickSelection() {
        return this.quickAttributes().some((attribute) => {
            const value = this.filters[attribute.id];
            return value !== undefined && value !== null && value !== '';
        });
    },

    continueCurrentQuickStage() {
        this.open = true;
        this.searchMode = true;
        this.syncQuickStage();
    },

    buildQuickQuery() {
        const parts = [this.selectedModelLabel];
        this.quickAttributes().forEach((attribute) => {
            const value = this.filters[attribute.id];
            if (value !== undefined && value !== null && value !== '') {
                parts.push(`${value}${attribute.unit ? ` ${attribute.unit}` : ''}`);
            }
        });

        return parts.filter(Boolean).join(' · ');
    },

    selectQuickAttribute(attribute, value) {
        this.filters[attribute.id] = value;
        const stages = this.quickAttributes();
        const nextIndex = stages.findIndex((stage) => {
            const selected = this.filters[stage.id];
            return selected === undefined || selected === null || selected === '' || (Array.isArray(selected) && selected.length === 0);
        });
        this.quickStageIndex = nextIndex >= 0 ? nextIndex : stages.length;
        this.query = this.buildQuickQuery();
        this.updateQueryDirection(this.query);
        this.syncQuickStage();

        if (this.quickStep !== 'done') {
            this.loadAttributes();
            this.search();
            this.open = true;
            this.refocusSearchInput();
            return;
        }

        this.open = false;
        this.refocusSearchInput();
    },

    handleSearchBackspace(event) {
        if (!this.catalogSearch || !this.selectedModelId || !this.modelSelectionSnapshot) return;

        const input = event.currentTarget;
        const query = this.normalizedSearchValue(this.query);
        const model = this.normalizedSearchValue(this.selectedModelLabel);
        if (!input || input.selectionStart !== input.selectionEnd || input.selectionStart !== input.value.length || query !== model) return;

        event.preventDefault();
        clearTimeout(this.searchTimer);
        this.requestController?.abort();
        this.requestController = null;
        this.loading = false;

        const snapshot = this.modelSelectionSnapshot;
        this.modelSelectionSnapshot = null;
        this.query = snapshot.query;
        this.searchQuery = snapshot.searchQuery;
        this.selectedBrandId = snapshot.selectedBrandId;
        this.selectedModelId = snapshot.selectedModelId;
        this.selectedModelLabel = snapshot.selectedModelLabel;
        this.suggestions = snapshot.suggestions;
        this.dynamicFacets = snapshot.dynamicFacets;
        this.facetContext = snapshot.facetContext;
        this.featureSearch = snapshot.featureSearch;
        this.attributes = snapshot.attributes;
        this.filters = snapshot.filters;
        this.quickStep = 'storage';
        this.quickStageIndex = 0;
        this.updateQueryDirection(this.query);
        this.resetKeyboardSelection();
        this.open = true;
        this.searchMode = true;
        this.refocusSearchInput();
    },

    resetModelSelection() {
        this.modelSelectionSnapshot = null;
        this.selectedBrandId = '';
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.query = '';
        this.searchQuery = '';
        this.attributes = [];
        this.filters = {};
        this.quickStep = 'storage';
        this.quickStageIndex = 0;
        this.open = false;
    },

    isQuickAttributeVisible(attribute) {
        if (attribute.slug !== 'color') return true;
        const storage = this.attributes.find((item) => item.slug === 'storage');
        return !storage || Boolean(this.filters[storage.id]);
    },

    async attributeChanged() {
        await this.loadAttributes();
    },
});

window.storefrontDirectory = (citiesEndpoint, initialProvinceId = '', initialCityIds = []) => ({
    citiesEndpoint,
    provinceId: initialProvinceId || '',
    cityIds: (initialCityIds || []).map(String),
    cities: [],
    citiesLoading: false,
    citiesController: null,
    locationLoading: false,
    locationModalOpen: false,
    locationError: '',
    locationLabel: initialCityIds?.length ? initialCityIds.length + ' شهر' : (initialProvinceId ? 'همه شهرهای استان' : 'همه ایران'),

    init() {
        if (this.provinceId) this.loadCities(false);
    },

    async loadCities(resetCities = true) {
        this.citiesController?.abort();
        this.citiesController = null;
        if (resetCities) {
            this.cityIds = [];
            this.locationLabel = this.provinceId ? 'همه شهرهای استان' : 'همه ایران';
        }
        this.cities = [];
        if (!this.provinceId) return;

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

    toggleCity(cityId) {
        const id = String(cityId);
        this.cityIds = this.cityIds.includes(id)
            ? this.cityIds.filter((item) => item !== id)
            : [...this.cityIds, id];
        if (this.cityIds.length === 1) {
            this.locationLabel = this.cities.find((city) => String(city.id) === id)?.name || '۱ شهر';
        } else if (this.cityIds.length > 1) {
            this.locationLabel = this.cityIds.length + ' شهر';
        } else {
            this.locationLabel = this.provinceId ? 'همه شهرهای استان' : 'همه ایران';
        }
    },

    openLocationPicker() {
        this.locationModalOpen = true;
        this.locationError = '';
        this.useLocation();
    },

    confirmLocation() {
        this.locationModalOpen = false;
        this.locationError = '';
    },

    clearLocation() {
        this.provinceId = '';
        this.cityIds = [];
        this.cities = [];
        this.locationLabel = 'همه ایران';
        this.locationError = '';
        this.locationModalOpen = false;
    },

    useLocation() {
        if (!navigator.geolocation) {
            this.locationError = 'مرورگر شما از مکان‌یابی پشتیبانی نمی‌کند؛ محدوده را دستی انتخاب کنید.';
            return;
        }

        if (!window.isSecureContext) {
            this.locationError = 'مکان‌یابی فقط در HTTPS یا localhost فعال می‌شود.';
            return;
        }

        this.locationLoading = true;
        this.locationError = '';
        navigator.geolocation.getCurrentPosition(async (position) => {
            try {
                const params = new URLSearchParams({ latitude: position.coords.latitude, longitude: position.coords.longitude });
                const response = await fetch('/locations/reverse?' + params, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const location = await response.json();
                if (!response.ok || !location.city_id) throw new Error('Location not found');
                this.provinceId = String(location.province_id || '');
                this.cityIds = [String(location.city_id)];
                this.locationLabel = location.city_name || 'موقعیت شما';
                await this.loadCities(false);
                this.locationModalOpen = false;
            } catch {
                this.locationError = 'موقعیت پیدا نشد؛ استان و شهر یا چند شهر را دستی انتخاب کنید.';
            } finally {
                this.locationLoading = false;
            }
        }, (error) => {
            this.locationLoading = false;
            this.locationError = error?.code === 1
                ? 'اجازه مکان‌یابی داده نشد. اگر قبلاً آن را رد کرده‌اید، از قفل کنار آدرس سایت اجازه Location را روی Allow بگذارید و دوباره تلاش کنید.'
                : error?.code === 3
                    ? 'دریافت موقعیت بیش از حد طول کشید؛ دوباره تلاش کنید یا محدوده را دستی انتخاب کنید.'
                    : 'موقعیت شما دریافت نشد؛ دوباره تلاش کنید یا محدوده را دستی انتخاب کنید.';
        }, { enableHighAccuracy: false, timeout: 15000, maximumAge: 0 });
    },
});

window.shareLink = (url) => ({
    url,
    copied: false,
    async share() {
        if (navigator.share) {
            await navigator.share({ title: document.title, url: this.url });
            return;
        }

        await this.copy();
    },

    async copy() {
        try {
            await navigator.clipboard.writeText(this.url);
        } catch {
            const input = document.createElement('input');
            input.value = this.url;
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            input.remove();
        }

        this.copied = true;
        window.setTimeout(() => this.copied = false, 2000);
    },
});

window.pullToRefresh = () => ({
    startY: null,
    startX: null,
    pullDistance: 0,
    distance: 0,
    refreshing: false,
    refreshThreshold: 120,
    indicatorThreshold: 24,

    touchStart(event) {
        const touch = event.touches[0];
        if (!touch || event.touches.length !== 1 || window.scrollY > 0) return;
        if (event.target.closest('a, button, input, textarea, select, [role="button"], [role="dialog"]')) return;

        this.startY = touch.clientY;
        this.startX = touch.clientX;
        this.pullDistance = 0;
        this.distance = 0;
    },

    touchMove(event) {
        if (this.startY === null || this.refreshing) return;
        if (event.touches.length !== 1) {
            this.resetGesture();
            return;
        }

        const touch = event.touches[0];
        const deltaY = touch.clientY - this.startY;
        const deltaX = touch.clientX - this.startX;

        if (Math.abs(deltaX) > 16 && Math.abs(deltaX) > Math.abs(deltaY)) {
            this.resetGesture();
            return;
        }

        this.pullDistance = Math.max(deltaY, 0);
        this.distance = Math.min(Math.max(deltaY - this.indicatorThreshold, 0), 96);
    },

    touchEnd() {
        if (this.pullDistance >= this.refreshThreshold) {
            this.refreshing = true;
            window.location.reload();
            return;
        }

        this.resetGesture();
    },

    resetGesture() {
        this.startY = null;
        this.startX = null;
        this.pullDistance = 0;
        this.distance = 0;
    },
});

window.pwaInstallPrompt = () => ({
    deferredPrompt: null,
    canInstall: false,
    dismissed: false,
    installed: false,
    isIos: false,

    init() {
        this.dismissed = window.localStorage.getItem('digistocki-pwa-install-dismissed') === '1';
        this.installed = window.matchMedia('(display-mode: standalone)').matches
            || window.navigator.standalone === true;
        this.isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent)
            || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);

        window.addEventListener('beforeinstallprompt', (event) => {
            // Let Chromium show its native install UI. Calling preventDefault()
            // without a later prompt() produces a console warning and leaves
            // the install event in a blocked state.
            this.deferredPrompt = event;
            this.canInstall = false;
        });

        window.addEventListener('appinstalled', () => {
            this.installed = true;
            this.canInstall = false;
            this.deferredPrompt = null;
            window.localStorage.removeItem('digistocki-pwa-install-dismissed');
        });
    },

    async install() {
        if (!this.deferredPrompt) return;

        const promptEvent = this.deferredPrompt;
        this.deferredPrompt = null;
        promptEvent.prompt();
        const { outcome } = await promptEvent.userChoice;

        if (outcome === 'accepted') {
            this.installed = true;
            this.canInstall = false;
        }
    },

    dismiss() {
        this.dismissed = true;
        this.canInstall = false;
        window.localStorage.setItem('digistocki-pwa-install-dismissed', '1');
    },
});

window.networkStatus = (probeUrl) => ({
    online: true,
    probeUrl,
    probeRequestId: 0,
    probeTimer: null,

    init() {
        this.verifyConnection();

        window.addEventListener('online', () => this.verifyConnection());
        window.addEventListener('offline', () => this.verifyConnection());
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) this.verifyConnection();
        });

        this.probeTimer = window.setInterval(() => {
            if (!document.hidden) this.verifyConnection();
        }, 30000);
    },

    async verifyConnection() {
        const requestId = ++this.probeRequestId;
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 5000);

        try {
            const response = await fetch(this.probeUrl, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });

            if (requestId === this.probeRequestId) {
                this.online = response.status === 204 && response.headers.get('X-DigiStocki-Connectivity') === 'ok';
            }
        } catch (_) {
            if (requestId === this.probeRequestId) this.online = false;
        } finally {
            window.clearTimeout(timeout);
        }
    },
});

window.imagePicker = (maxMb = 5, maxFiles = 8, initialPrimaryImageId = '', mediaEndpoint = '', initialMediaUserId = '') => ({
    previews: [],
    fileInput: null,
    invalid: false,
    message: '',
    primaryIndex: '0',
    primaryImageId: initialPrimaryImageId ? String(initialPrimaryImageId) : '',
    mediaEndpoint,
    mediaUserId: initialMediaUserId ? String(initialMediaUserId) : '',
    mediaItems: [],
    selectedMedia: [],
    mediaPrimaryId: '',
    mediaOpen: false,
    mediaLoading: false,
    mediaMessage: '',

    init() {
        window.addEventListener('listing-media-user-changed', (event) => {
            this.mediaUserId = event.detail?.userId ? String(event.detail.userId) : '';
            this.mediaItems = [];
            this.selectedMedia = [];
            this.mediaPrimaryId = '';
            this.mediaOpen = false;
        });
    },

    mediaCount() {
        return this.previews.length + this.selectedMedia.length;
    },

    async openMedia() {
        if (!this.mediaEndpoint) {
            this.mediaOpen = true;
            this.mediaMessage = 'مسیر بارگذاری تصاویر قبلی تنظیم نشده است.';
            return;
        }
        this.mediaOpen = true;
        this.mediaLoading = true;
        this.mediaMessage = '';
        try {
            const url = new URL(this.mediaEndpoint, window.location.origin);
            if (this.mediaUserId) url.searchParams.set('user_id', this.mediaUserId);
            const response = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'بارگذاری رسانه‌ها انجام نشد.');
            this.mediaItems = Array.isArray(data.media) ? data.media : [];
        } catch (error) {
            this.mediaMessage = error.message || 'بارگذاری رسانه‌ها انجام نشد.';
        } finally {
            this.mediaLoading = false;
        }
    },

    toggleMedia(media) {
        const id = String(media.id);
        const index = this.selectedMedia.findIndex((item) => String(item.id) === id);
        if (index >= 0) {
            this.selectedMedia.splice(index, 1);
            if (this.mediaPrimaryId === id) this.mediaPrimaryId = this.selectedMedia[0] ? String(this.selectedMedia[0].id) : '';
            return;
        }
        if (this.mediaCount() >= maxFiles) {
            this.mediaMessage = `حداکثر ${maxFiles} تصویر قابل انتخاب است.`;
            return;
        }
        this.selectedMedia.push(media);
        this.mediaMessage = '';
        if (this.primaryImageId === '' && this.mediaPrimaryId === '' && this.previews.length === 0) this.mediaPrimaryId = id;
    },

    setMediaPrimary(id) {
        this.mediaPrimaryId = id ? String(id) : '';
        if (this.mediaPrimaryId) {
            this.primaryImageId = '';
            this.primaryIndex = '';
        }
    },

    setPrimary(index = '', imageId = '') {
        this.primaryIndex = imageId ? '' : String(index);
        this.primaryImageId = imageId ? String(imageId) : '';
        if (imageId || index !== '') this.mediaPrimaryId = '';
    },

    syncFiles() {
        if (!this.fileInput || typeof DataTransfer === 'undefined') return;

        const transfer = new DataTransfer();
        this.previews.forEach((preview) => transfer.items.add(preview.file));
        this.fileInput.files = transfer.files;
    },

    removePreview(index) {
        const preview = this.previews[index];
        if (!preview) return;

        URL.revokeObjectURL(preview.url);
        this.previews.splice(index, 1);
        this.syncFiles();

        if (this.primaryImageId !== '') return;

        const currentPrimaryIndex = Number(this.primaryIndex);
        if (!this.previews.length) {
            this.primaryIndex = '';
        } else if (index === currentPrimaryIndex) {
            this.primaryIndex = String(Math.min(index, this.previews.length - 1));
        } else if (index < currentPrimaryIndex) {
            this.primaryIndex = String(currentPrimaryIndex - 1);
        }
    },

    select(event) {
        this.revokePreviews();
        this.fileInput = event.target;
        const files = Array.from(event.target.files || []);
        const oversized = files.filter((file) => file.size > maxMb * 1024 * 1024);
        const availableSlots = Math.max(0, maxFiles - this.selectedMedia.length);
        const validFiles = files.filter((file) => file.size <= maxMb * 1024 * 1024).slice(0, availableSlots);
        this.invalid = files.length > availableSlots || oversized.length > 0;
        this.message = oversized.length > 0
            ? `حجم تصویر «${oversized[0].name}» بیشتر از ${maxMb} مگابایت است و از انتخاب‌ها حذف شد.`
            : files.length > availableSlots
                ? `حداکثر ${maxFiles} تصویر قابل انتخاب است؛ تصاویر اضافی حذف شدند.`
                : '';
        if (typeof DataTransfer !== 'undefined') {
            const transfer = new DataTransfer();
            validFiles.forEach((file) => transfer.items.add(file));
            event.target.files = transfer.files;
        } else if (this.invalid) {
            event.target.value = '';
        }
        if (validFiles.length > 0 && this.mediaPrimaryId !== '') {
            this.mediaPrimaryId = '';
            if (this.primaryImageId === '') this.primaryIndex = '0';
        }
        if (this.primaryImageId === '' && validFiles.length > 0 && Number(this.primaryIndex) >= validFiles.length) {
            this.primaryIndex = '0';
        }
        this.previews = validFiles.map((file) => ({
            file,
            name: file.name,
            url: URL.createObjectURL(file),
        }));

        if (!validFiles.length && this.primaryImageId === '' && this.mediaPrimaryId === '') this.primaryIndex = '';
    },

    revokePreviews() {
        this.previews.forEach((preview) => URL.revokeObjectURL(preview.url));
        this.previews = [];
    },
});

window.listingSearch = (suggestionsEndpoint, modelsEndpoint, attributesEndpoint, citiesEndpoint, initialModelId = null, initialAttributes = [], initialFilters = {}, initialProvinceId = '', initialCityId = '', initialQuery = '', initialBrandId = '', initialMinPrice = '', initialMaxPrice = '', initialSort = 'newest', initialPriceCeiling = 1000000000, initialCityIds = [], initialPriceFloor = 0, initialActiveOnly = true) => ({
    suggestionsEndpoint,
    modelsEndpoint,
    attributesEndpoint,
    citiesEndpoint,
    query: initialQuery || '',
    searchQuery: initialQuery || '',
    selectedBrandId: initialBrandId || '',
    selectedModelId: initialModelId || '',
    selectedModelLabel: '',
    provinceId: initialProvinceId || '',
    cityId: initialCityId || '',
    cityIds: (Array.isArray(initialCityIds) ? initialCityIds : (initialCityIds ? [initialCityIds] : [])).map(String).length
        ? (Array.isArray(initialCityIds) ? initialCityIds : [initialCityIds]).map(String)
        : (initialCityId ? [String(initialCityId)] : []),
    priceFloor: Number(initialPriceFloor) || 0,
    priceCeiling: Number(initialPriceCeiling) || 1000000000,
    priceStep: 100000,
    minPrice: Number(initialMinPrice) || Number(initialPriceFloor) || 0,
    maxPrice: Number(initialMaxPrice) || Number(initialPriceCeiling) || 1000000000,
    sort: initialSort || 'newest',
    activeOnly: initialActiveOnly !== false,
    cities: [],
    citiesLoading: false,
    suggestions: { brands: [], models: [] },
    models: [],
    modelsLoading: false,
    attributes: initialAttributes || [],
    filters: initialFilters || {},
    loading: false,
    attributesLoading: false,
    quickStep: 'storage',
    resultsLoading: false,
    open: false,
    filtersOpen: false,
    searchTimer: null,
    requestController: null,
    modelsController: null,
    resultsController: null,
    citiesController: null,
    attributesController: null,

    init() {
        this.minPrice = Math.max(this.priceFloor, Math.min(this.minPrice || this.priceFloor, this.priceCeiling));
        this.maxPrice = Math.max(this.minPrice, Math.min(this.maxPrice || this.priceCeiling, this.priceCeiling));
        this.syncQuickStep();
        this.popstateHandler = () => this.fetchResults(window.location.href, 'none', true);
        window.addEventListener('popstate', this.popstateHandler);
        this.loadModels(this.selectedBrandId);
        if (this.provinceId) this.loadCities(false);
    },

    async loadModels(brandId = '') {
        this.modelsController?.abort();
        const controller = new AbortController();
        this.modelsController = controller;
        if (!brandId) {
            this.models = [];
            this.modelsLoading = false;
            this.modelsController = null;
            return;
        }
        this.modelsLoading = true;
        const params = new URLSearchParams();
        if (brandId) params.set('brand_id', brandId);
        params.set('scope', 'search');
        params.set('active_only', this.activeOnly ? '1' : '0');

        try {
            const response = await fetch(`${this.modelsEndpoint}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Model request failed');
            this.models = await response.json();
        } catch (error) {
            if (error.name !== 'AbortError') this.models = [];
        } finally {
            if (this.modelsController === controller) {
                this.modelsController = null;
                this.modelsLoading = false;
            }
        }
    },

    async loadCities(resetCity = true) {
        if (resetCity) {
            this.cityId = '';
            this.cityIds = [];
        }
        this.citiesController?.abort();
        this.citiesController = null;
        this.cities = [];
        this.citiesLoading = false;
        if (!this.provinceId) return;

        const controller = new AbortController();
        this.citiesController = controller;
        this.citiesLoading = true;
        try {
            const response = await fetch(this.citiesEndpoint + '/' + this.provinceId + '/cities', {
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

    async applyFilters(event) {
        const form = event.target;
        const url = new URL(form.action, window.location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        form.closest('aside')?.querySelector('[data-drawer-hide]')?.click();
        this.filtersOpen = false;
        await this.fetchResults(url.toString(), 'push');
    },

    syncPriceRange(changed) {
        this.minPrice = Math.max(this.priceFloor, Math.min(Number(this.minPrice) || this.priceFloor, this.priceCeiling));
        this.maxPrice = Math.max(0, Math.min(Number(this.maxPrice) || this.priceCeiling, this.priceCeiling));
        if (this.minPrice > this.maxPrice) {
            if (changed === 'min') this.maxPrice = this.minPrice;
            else this.minPrice = this.maxPrice;
        }
    },

    formatPrice(value) {
        return new Intl.NumberFormat('fa-IR').format(Number(value) || 0);
    },

    colorHex(value) {
        return window.listingColorHexValue?.(value) || '#94a3b8';
    },

    attributeOptions(attribute) {
        return Array.isArray(attribute.values)
            ? attribute.values
            : (Array.isArray(attribute.options) ? attribute.options : []);
    },

    quickAttributes() {
        return this.attributes.filter((attribute) => ['storage', 'color'].includes(attribute.slug));
    },

    isQuickAttributeVisible(attribute) {
        return true;
    },

    activeFilterCount() {
        const dynamic = Object.values(this.filters || {}).filter((value) => Array.isArray(value)
            ? value.some((item) => item !== null && item !== '')
            : value !== null && value !== '').length;

        return [this.query, this.selectedBrandId, this.selectedModelId, this.provinceId]
            .filter(Boolean).length + (this.cityIds.length ? 1 : 0) + (this.minPrice > this.priceFloor ? 1 : 0) + (this.maxPrice < this.priceCeiling ? 1 : 0) + (!this.activeOnly ? 1 : 0) + dynamic;
    },

    async paginateResults(event) {
        const link = event.target.closest('.listing-pagination a, .listing-filter-chip');
        if (!link) return;

        event.preventDefault();
        const syncState = link.classList.contains('listing-filter-chip');
        await this.fetchResults(link.href, syncState ? 'push' : 'replace', syncState);
    },

    async fetchResults(url, historyMode = 'replace', syncState = false) {
        this.resultsController?.abort();
        const controller = new AbortController();
        this.resultsController = controller;
        this.resultsLoading = true;

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Results request failed');
            const data = await response.json();
            const container = document.getElementById('listing-results');
            if (container && data.html) {
                container.innerHTML = data.html;
                window.refreshFlowbiteTooltips?.();
                window.initInfiniteListingFeeds?.(container);
                window.initHorizontalDragScroll?.(container);
            }
            if (historyMode === 'push') window.history.pushState({}, '', url);
            if (historyMode === 'replace') window.history.replaceState({}, '', url);
            window.dispatchEvent(new CustomEvent('listing-sort-sync', {
                detail: { sort: data.sort || 'newest', nearCityId: data.near_city_id || 0, nearCityName: data.near_city_name || '' },
            }));
            if (syncState) await this.syncFormFromUrl(new URL(url, window.location.href));
            if (historyMode === 'none') {
                document.getElementById('listing-results')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        } catch (error) {
            if (error.name !== 'AbortError') window.location.assign(url);
        } finally {
            if (this.resultsController === controller) {
                this.resultsController = null;
                this.resultsLoading = false;
            }
        }
    },

    async syncFormFromUrl(url) {
        this.query = url.searchParams.get('q') || '';
        this.searchQuery = this.query;
        this.selectedBrandId = url.searchParams.get('brand_id') || '';
        this.selectedModelId = url.searchParams.get('phone_model_id') || '';
        this.provinceId = url.searchParams.get('province_id') || '';
        this.cityId = url.searchParams.get('city_id') || '';
        this.cityIds = [...new Set(url.searchParams.getAll('city_ids[]').concat(url.searchParams.getAll('city_ids')).filter(Boolean).map(String))];
        if (!this.cityIds.length && this.cityId) this.cityIds = [String(this.cityId)];
        this.minPrice = Number(url.searchParams.get('min_price')) || this.priceFloor;
        this.maxPrice = Number(url.searchParams.get('max_price')) || this.priceCeiling;
        this.sort = url.searchParams.get('sort') || 'newest';
        this.activeOnly = url.searchParams.get('active_only') !== '0';
        this.filters = {};
        url.searchParams.forEach((value, key) => {
            const match = key.match(/^filters\[(\d+)\](\[\])?$/);
            if (!match || value === '') return;
            const attributeId = match[1];
            this.filters[attributeId] = match[2]
                ? [...(Array.isArray(this.filters[attributeId]) ? this.filters[attributeId] : []), value]
                : value;
        });
        this.open = false;
        this.suggestions = { brands: [], models: [] };
        await this.loadModels(this.selectedBrandId);
        this.selectedModelLabel = this.models.find((model) => String(model.id) === String(this.selectedModelId))?.label || this.query;
        if (this.selectedModelId) await this.loadAttributes();
        else {
            this.cancelAttributeRequest();
            this.attributes = [];
        }
        if (this.provinceId) await this.loadCities(false);
        else {
            this.cityId = '';
            this.cityIds = [];
            this.cities = [];
        }
    },

    cancelSuggestionRequest() {
        this.requestController?.abort();
        this.requestController = null;
    },

    search() {
        clearTimeout(this.searchTimer);
        const query = this.query.trim();
        this.searchQuery = query;

        if (query.length < 2) {
            this.cancelSuggestionRequest();
            this.suggestions = { brands: [], models: [] };
            this.loading = false;
            this.open = false;
            return;
        }

        this.searchTimer = setTimeout(() => this.fetchSuggestions(query), 250);
    },

    async fetchSuggestions(query) {
        this.cancelSuggestionRequest();
        const controller = new AbortController();
        this.requestController = controller;
        this.loading = true;
        this.open = true;

        try {
            const params = new URLSearchParams({
                q: query,
                active_only: this.activeOnly ? '1' : '0',
            });
            const response = await fetch(`${this.suggestionsEndpoint}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });

            if (!response.ok) throw new Error('Search request failed');
            this.suggestions = await response.json();
        } catch (error) {
            if (error.name !== 'AbortError') this.suggestions = { brands: [], models: [] };
        } finally {
            if (this.requestController === controller) {
                this.requestController = null;
                this.loading = false;
            }
        }
    },

    async selectBrand(brand) {
        this.selectedBrandId = brand.id;
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.query = brand.label;
        this.searchQuery = brand.label;
        this.cancelAttributeRequest();
        this.attributes = [];
        this.filters = {};
        this.quickStep = 'storage';
        this.cancelSuggestionRequest();
        this.open = false;
        await this.loadModels(brand.id);
    },

    async selectBrandId(brandId) {
        this.selectedBrandId = brandId || '';
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.query = '';
        this.searchQuery = '';
        this.cancelAttributeRequest();
        this.attributes = [];
        this.filters = {};
        this.quickStep = 'storage';
        await this.loadModels(this.selectedBrandId);
    },

    async selectModel(model) {
        const previousModelId = this.selectedModelId;
        this.selectedBrandId = model.brand_id;
        this.selectedModelId = model.id;
        this.selectedModelLabel = model.label;
        this.query = model.label;
        this.searchQuery = model.label;
        if (previousModelId !== model.id) this.filters = {};
        this.quickStep = 'storage';
        this.open = false;
        await this.loadAttributes();
    },

    async selectModelId(modelId) {
        const model = this.models.find((item) => String(item.id) === String(modelId));
        this.selectedModelId = modelId;
        this.selectedBrandId = model?.brand_id || '';
        this.selectedModelLabel = model?.label || this.query;
        this.query = this.selectedModelLabel;
        this.searchQuery = this.query;
        this.filters = {};
        this.quickStep = 'storage';
        await this.loadAttributes();
    },

    async loadAttributes() {
        this.cancelAttributeRequest();

        if (!this.selectedModelId) {
            this.attributes = [];
            return;
        }

        const controller = new AbortController();
        this.attributesController = controller;
        this.attributesLoading = true;

        try {
            const params = new URLSearchParams({ active_only: this.activeOnly ? '1' : '0' });
            Object.entries(this.filters || {}).forEach(([attributeId, value]) => {
                if (Array.isArray(value)) value.forEach((item) => item && params.append(`filters[${attributeId}][]`, item));
                else if (value !== null && value !== '') params.set(`filters[${attributeId}]`, value);
            });
            const response = await fetch(`${this.attributesEndpoint}/${this.selectedModelId}/attributes?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });

            if (!response.ok) throw new Error('Attribute request failed');
            this.attributes = await response.json();
            this.syncQuickStep();
        } catch (error) {
            if (error.name !== 'AbortError') this.attributes = [];
        } finally {
            if (this.attributesController === controller) {
                this.attributesController = null;
                this.attributesLoading = false;
            }
        }
    },

    cancelAttributeRequest() {
        this.attributesController?.abort();
        this.attributesController = null;
        this.attributesLoading = false;
    },

    async attributeChanged() {
        await this.loadAttributes();
    },

    syncQuickStep() {
        const storage = this.attributes.find((attribute) => attribute.slug === 'storage');
        const color = this.attributes.find((attribute) => attribute.slug === 'color');
        if (color && this.filters[color.id] !== undefined && this.filters[color.id] !== '') {
            this.quickStep = 'done';
        } else if (this.quickStep === 'color' && storage && this.filters[storage.id] === '') {
            // “همه حافظه‌ها” is a valid choice; keep the flow on the color step.
            this.quickStep = 'color';
        } else if (storage && this.filters[storage.id] !== undefined && this.filters[storage.id] !== '') {
            this.quickStep = 'color';
        } else {
            this.quickStep = 'storage';
        }
    },

    quickAttribute(slug) {
        return this.attributes.find((attribute) => attribute.slug === slug);
    },

    quickOptions(slug) {
        const attribute = this.quickAttribute(slug);
        return attribute ? this.attributeOptions(attribute) : [];
    },

    selectQuickAttribute(attribute, value) {
        this.filters[attribute.id] = value;
        if (attribute.slug === 'storage') {
            this.quickStep = 'color';
            this.query = `${this.selectedModelLabel} · ${value}${attribute.unit ? ` ${attribute.unit}` : ''}`;
            this.loadAttributes();
            this.open = true;
            return;
        }

        this.quickStep = 'done';
        const storage = this.quickAttribute('storage');
        const storageValue = storage ? this.filters[storage.id] : '';
        this.query = `${this.selectedModelLabel}${storageValue ? ` · ${storageValue} GB` : ''} · ${value}`;
        this.open = false;
    },

    reset() {
        this.query = '';
        this.searchQuery = '';
        this.selectedBrandId = '';
        this.selectedModelId = '';
        this.selectedModelLabel = '';
        this.modelsController?.abort();
        this.modelsController = null;
        this.modelsLoading = false;
        this.models = [];
        this.provinceId = '';
        this.cityId = '';
        this.cityIds = [];
        this.minPrice = this.priceFloor;
        this.maxPrice = this.priceCeiling;
        this.sort = 'newest';
        this.activeOnly = true;
        this.citiesController?.abort();
        this.citiesController = null;
        this.resultsController?.abort();
        this.resultsController = null;
        this.cancelAttributeRequest();
        this.resultsLoading = false;
        this.citiesLoading = false;
        this.cities = [];
        this.attributes = [];
        this.filters = {};
        this.quickStep = 'storage';
        this.suggestions = { brands: [], models: [] };
        this.cancelSuggestionRequest();
        this.open = false;
        this.loadModels();
    },

    toggleCity(cityId) {
        const id = String(cityId);
        this.cityIds = this.cityIds.includes(id)
            ? this.cityIds.filter((item) => item !== id)
            : [...this.cityIds, id];
        this.cityId = this.cityIds[0] || '';
    },

    clearCities() {
        this.cityIds = [];
        this.cityId = '';
    },
});

window.listingWizard = () => ({
    modelsEndpoint: '',
    wizardEndpoint: '',
    attributesEndpoint: '',
    citiesEndpoint: '',
    step: 1,
    brandId: '',
    seriesId: '',
    modelId: '',
    models: [],
    attributes: [],
    values: {},
    provinceId: '',
    cityId: '',
    cities: [],
    attributesLoading: false,
    citiesLoading: false,
    modelsLoading: false,
    modelsController: null,
    attributesController: null,
    citiesController: null,
    titleInput: null,
    titleAttributes: [],
    titleLanguage: 'fa',
    fastMode: false,
    fastBrandName: '',
    fastLoading: false,
    wizardConfig: null,
    fastController: null,
    fastSwiperFocus: {},
    fastSwiperTimers: {},
    fastSwiperSuppressed: {},

    init() {
        const root = this.$root;
        this.modelsEndpoint = root.dataset.modelsEndpoint || '';
        this.wizardEndpoint = root.dataset.wizardEndpoint || '';
        this.cameraDeviceType = root.dataset.initialDeviceType || '';
        this.attributesEndpoint = this.modelsEndpoint;
        this.citiesEndpoint = root.dataset.citiesEndpoint || '';
        this.brandId = root.dataset.initialBrandId || '';
        this.seriesId = root.dataset.initialSeriesId || '';
        this.modelId = root.dataset.initialModelId || '';
        this.fastMode = Boolean(this.wizardEndpoint);
        this.provinceId = root.dataset.initialProvinceId || '';
        this.cityId = root.dataset.initialCityId || '';
        this.titleLanguage = root.dataset.titleLanguage || 'fa';
        this.titleInput = root.querySelector('[data-auto-listing-title]');
        if (this.titleInput) {
            this.titleInput.addEventListener('input', () => {
                this.titleInput.dataset.autoListingTitle = 'false';
            });
        }
        window.addEventListener('listing-attributes-changed', (event) => {
            this.titleAttributes = event.detail?.definitions || this.titleAttributes;
            this.updateGeneratedTitle(event.detail?.rows || []);
        });
        const attributesNode = root.querySelector('[data-listing-initial-attributes]');
        const valuesNode = root.querySelector('[data-listing-initial-values]');
        try { this.attributes = attributesNode ? JSON.parse(attributesNode.textContent || '[]') : []; } catch { this.attributes = []; }
        this.titleAttributes = this.attributes;
        try { this.values = valuesNode ? JSON.parse(valuesNode.textContent || '{}') : {}; } catch { this.values = {}; }
        if (!this.fastMode) this.$watch('brandId', (value, previous) => { if (value && value !== previous) this.loadModels(); });
        if (this.fastMode && this.brandId) this.loadFastWizard(false);
        else if (this.brandId) this.loadModels(false);
        if (this.modelId && !this.attributes.length) this.loadAttributes(false);
        if (this.provinceId) this.loadCities(false);
    },

    async loadFastWizard(reset = false) {
        this.fastController?.abort();
        if (!this.brandId || !this.wizardEndpoint) return;
        const controller = new AbortController();
        this.fastController = controller;
        this.fastLoading = true;
        const params = new URLSearchParams();
        if (this.cameraDeviceType) params.set('device_type', this.cameraDeviceType);
        if (this.seriesId) params.set('series_id', this.seriesId);
        if (this.modelId) params.set('model_id', this.modelId);
        try {
            const response = await fetch(`${this.wizardEndpoint}/${encodeURIComponent(this.brandId)}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Wizard request failed');
            this.wizardConfig = await response.json();
            this.models = this.wizardConfig.models || [];
            this.fastBrandName = this.wizardConfig.brand?.label || this.fastBrandName;
            if (this.modelId) await this.loadAttributes(false);
            this.updateGeneratedTitle();
        } catch (error) {
            if (error.name !== 'AbortError') this.wizardConfig = null;
        } finally {
            if (this.fastController === controller) {
                this.fastController = null;
                this.fastLoading = false;
            }
        }
    },

    fastStages() {
        return this.wizardConfig?.steps || [];
    },

    fastStageLabel(stage) {
        if (stage.type === 'series') return 'سری گوشی';
        if (stage.type === 'model') return 'مدل گوشی';
        return stage.attribute?.name || 'ویژگی گوشی';
    },

    fastColorHex(value) {
        return window.listingColorHexValue?.(value) || '#94a3b8';
    },

    fastStageOptions(stage) {
        if (stage.type === 'series') return this.wizardConfig?.series || [];
        if (stage.type === 'model') return this.wizardConfig?.models || [];
        if (stage.attribute?.type === 'boolean') return [{ id: '1', label: 'بله' }, { id: '0', label: 'خیر' }];
        return (stage.attribute?.options || []).map((value) => ({ id: value, label: stage.attribute?.option_labels?.[value] || value }));
    },

    fastStageValue(stage) {
        if (stage.type === 'series') return this.seriesId;
        if (stage.type === 'model') return this.modelId;
        return this.values?.[String(stage.attribute?.id)] ?? '';
    },

    fastSwiperKey(stage) {
        return `${stage.type}-${stage.attribute?.id || ''}`;
    },

    fastSwiperIsFocused(stage, option) {
        const key = this.fastSwiperKey(stage);
        const focused = this.fastSwiperFocus[key];
        if (focused !== undefined && focused !== '') return String(focused) === String(option.id);

        const current = this.fastStageValue(stage);
        if (current !== '' && current !== null && current !== undefined) return String(current) === String(option.id);

        return String(this.fastStageOptions(stage)[0]?.id ?? '') === String(option.id);
    },

    centerFastSwiper(container, stage, value = '') {
        if (stage.display_type !== 'swiper' || !container) return;

        const options = this.fastStageOptions(stage);
        const requestedValue = value !== '' && value !== null && value !== undefined
            ? String(value)
            : String(this.fastStageValue(stage) || options[0]?.id || '');
        const target = [...container.querySelectorAll('[data-fast-swiper-option="true"]')]
            .find((button) => String(button.dataset.fastSwiperValue) === requestedValue)
            || container.querySelector('[data-fast-swiper-option="true"]');
        if (!target) return;

        const key = this.fastSwiperKey(stage);
        this.fastSwiperFocus[key] = target.dataset.fastSwiperValue;
        this.fastSwiperSuppressed[key] = true;
        target.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        window.setTimeout(() => { delete this.fastSwiperSuppressed[key]; }, 350);
    },

    syncFastSwiper(container, stage, selectFocused = true) {
        if (stage.display_type !== 'swiper' || !container) return;

        const key = this.fastSwiperKey(stage);
        window.clearTimeout(this.fastSwiperTimers[key]);
        this.fastSwiperTimers[key] = window.setTimeout(() => {
            if (this.fastSwiperSuppressed[key]) return;

            const buttons = [...container.querySelectorAll('[data-fast-swiper-option="true"]')];
            if (!buttons.length) return;
            const containerRect = container.getBoundingClientRect();
            const center = containerRect.left + containerRect.width / 2;
            const target = buttons.reduce((closest, button) => {
                const rect = button.getBoundingClientRect();
                const distance = Math.abs((rect.left + rect.width / 2) - center);
                return !closest || distance < closest.distance ? { button, distance } : closest;
            }, null)?.button;
            const option = this.fastStageOptions(stage)[Number(target?.dataset.fastSwiperIndex)];
            if (!option) return;

            this.fastSwiperFocus[key] = String(option.id);
            if (selectFocused && String(this.fastStageValue(stage)) !== String(option.id)) {
                this.selectFastStage(stage, option);
            }
        }, 100);
    },

    fastStageIndex() {
        const stages = this.fastStages();
        if (!stages.length) return -1;
        const firstEmpty = stages.findIndex((stage) => {
            const value = this.fastStageValue(stage);
            return value === '' || value === null || value === undefined || (Array.isArray(value) && !value.length);
        });
        return firstEmpty < 0 ? stages.length - 1 : firstEmpty;
    },

    fastComplete() {
        if (!this.brandId || !this.modelId) return false;
        return this.fastStages().every((stage) => {
            if (!stage.required) return true;
            const value = this.fastStageValue(stage);
            return value !== '' && value !== null && value !== undefined && (!Array.isArray(value) || value.length > 0);
        });
    },

    async selectFastBrand(brand) {
        this.brandId = String(brand.id);
        this.fastBrandName = brand.label || '';
        this.seriesId = '';
        this.modelId = '';
        this.models = [];
        this.attributes = [];
        this.values = {};
        this.wizardConfig = null;
        window.dispatchEvent(new CustomEvent('listing-attributes-loaded', { detail: { attributes: [], values: {} } }));
        await this.loadFastWizard(true);
    },

    async selectFastStage(stage, option) {
        if (stage.type === 'series') {
            this.seriesId = String(option.id || '');
            this.modelId = '';
            this.attributes = [];
            this.values = {};
            window.dispatchEvent(new CustomEvent('listing-attributes-loaded', { detail: { attributes: [], values: {} } }));
            await this.loadFastWizard(true);
            return;
        }

        if (stage.type === 'model') {
            this.modelId = String(option.id || '');
            this.seriesId = option.series_id ? String(option.series_id) : this.seriesId;
            this.attributes = [];
            this.values = {};
            window.dispatchEvent(new CustomEvent('listing-attributes-loaded', { detail: { attributes: [], values: {} } }));
            await this.loadFastWizard(false);
            return;
        }

        const attributeId = String(stage.attribute?.id || '');
        if (!attributeId) return;
        this.values = { ...this.values, [attributeId]: option.id ?? '' };
        window.dispatchEvent(new CustomEvent('listing-attributes-loaded', { detail: { attributes: this.attributes, values: this.values } }));
        this.updateGeneratedTitle();
    },

    async loadModels(resetModel = true) {
        this.modelsController?.abort();
        this.modelsController = null;
        if (resetModel) {
            this.modelId = '';
            this.attributes = [];
            this.values = {};
            window.dispatchEvent(new CustomEvent('listing-attributes-loaded', { detail: { attributes: [], values: {} } }));
        }
        this.models = [];
        if (!this.brandId) {
            this.modelsLoading = false;
            return;
        }

        const controller = new AbortController();
        this.modelsController = controller;
        this.modelsLoading = true;
        try {
            const response = await fetch(`${this.modelsEndpoint}?brand_id=${encodeURIComponent(this.brandId)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Model request failed');
            this.models = await response.json();
            this.updateGeneratedTitle();
        } catch (error) {
            if (error.name !== 'AbortError') this.models = [];
        } finally {
            if (this.modelsController === controller) {
                this.modelsController = null;
                this.modelsLoading = false;
            }
        }
    },

    async loadAttributes(resetValues = true) {
        this.attributesController?.abort();
        this.attributesController = null;
        this.attributesLoading = true;
        this.attributes = [];
        if (resetValues) this.values = {};
        window.dispatchEvent(new CustomEvent('listing-attributes-loaded', { detail: { attributes: [], values: this.values } }));

        if (!this.modelId) {
            this.attributesLoading = false;
            return;
        }

        const controller = new AbortController();
        this.attributesController = controller;

        try {
            const response = await fetch(`${this.attributesEndpoint}/${this.modelId}/attributes?all=1`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Attribute request failed');
            this.attributes = await response.json();
            this.titleAttributes = this.attributes;
            window.dispatchEvent(new CustomEvent('listing-attributes-loaded', { detail: { attributes: this.attributes, values: this.values } }));
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.attributes = [];
                window.dispatchEvent(new CustomEvent('listing-attributes-loaded', { detail: { attributes: [], values: this.values } }));
            }
        } finally {
            if (this.attributesController === controller) {
                this.attributesController = null;
                this.attributesLoading = false;
            }
        }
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

    next() {
        if (this.step === 1 && !this.modelId) return;
        if (this.step < 4) this.step += 1;
    },

    previous() {
        if (this.step > 1) this.step -= 1;
    },

    updateGeneratedTitle(rows = []) {
        if (!this.titleInput || this.titleInput.dataset.autoListingTitle !== 'true') return;
        const titleRows = rows.length
            ? rows
            : Object.entries(this.values || {}).map(([attributeId, value]) => ({ attributeId, value }));
        const title = window.listingTitleGenerator?.generate({
            root: this.$root,
            models: this.models,
            modelId: this.modelId,
            definitions: this.titleAttributes,
            rows: titleRows,
            language: this.titleLanguage,
            brandName: this.titleLanguage === 'en'
                ? (this.wizardConfig?.brand?.secondary || this.fastBrandName)
                : this.fastBrandName,
        });
        if (title) this.titleInput.value = title;
    },
});

const composeAlpineComponents = (base, extension) => {
    const baseInit = base.init;
    const extensionInit = extension.init;

    return {
        ...base,
        ...extension,
        init(...args) {
            if (typeof baseInit === 'function') baseInit.apply(this, args);
            if (typeof extensionInit === 'function') extensionInit.apply(this, args);
        },
    };
};

installCameraListingLinks();
window.listingWizardWithMedia = (...args) => composeAlpineComponents(
    composeAlpineComponents(window.listingWizard(), window.imagePicker(...args)),
    cameraListing(),
);

window.moneyInput = (initial = '') => ({
    raw: '',
    display: '',

    init() {
        this.setRaw(initial);
    },

    normalize(value) {
        return String(value ?? '')
            .replace(/[۰-۹٠-٩]/g, (digit) => {
                const persianIndex = '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit);
                return persianIndex >= 0 ? String(persianIndex) : String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit));
            })
            .replace(/\D/g, '');
    },

    setRaw(value) {
        this.raw = this.normalize(value);
        this.display = this.raw ? Number(this.raw).toLocaleString('fa-IR') : '';
    },

    formatInput(event) {
        const cursorValue = this.normalize(event.target.value);
        this.raw = cursorValue;
        this.display = cursorValue ? Number(cursorValue).toLocaleString('fa-IR') : '';
    },
});

window.favoriteToggle = (endpoint, initialFavorited = false, authenticated = false) => ({
    endpoint,
    favorited: initialFavorited,
    authenticated,
    loading: false,

    toggle() {
        if (!this.authenticated) {
            window.dispatchEvent(new CustomEvent('show-notification', { detail: { title: 'ورود لازم است', message: 'برای افزودن آگهی به علاقه‌مندی‌ها باید وارد سایت شوید.', tone: 'info' } }));

            return;
        }

        if (this.loading) return;
        this.loading = true;
        const previous = this.favorited;
        this.favorited = !previous;

        fetch(this.endpoint, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({}),
        }).then((response) => {
            if (!response.ok) throw new Error('Favorite request failed');
            return response.json();
        }).then((data) => {
            this.favorited = Boolean(data.favorited);
            window.dispatchEvent(new CustomEvent('show-notification', { detail: { title: this.favorited ? 'به علاقه‌مندی‌ها اضافه شد' : 'از علاقه‌مندی‌ها حذف شد', message: data.message || '', tone: this.favorited ? 'success' : 'info' } }));
        }).catch(() => {
            this.favorited = previous;
            window.dispatchEvent(new CustomEvent('show-notification', { detail: { title: 'خطا در ذخیره‌سازی', message: 'تغییر علاقه‌مندی انجام نشد؛ دوباره تلاش کنید.', tone: 'error' } }));
        }).finally(() => {
            this.loading = false;
        });
    },
});

window.listingCardGallery = (items = [], fallbackImage = '') => ({
    items: Array.isArray(items) ? items : [],
    fallbackImage,
    index: 0,

    get currentMedia() {
        return this.items[this.index] || { type: 'image', url: this.fallbackImage };
    },

    move(direction) {
        if (this.items.length < 2) return;
        this.index = (this.index + direction + this.items.length) % this.items.length;
    },
});

const showDashboardNotification = (title, message, tone = 'info') => {
    window.dispatchEvent(new CustomEvent('show-notification', { detail: { title, message, tone } }));
};

const formatDashboardPrice = (value) => new Intl.NumberFormat('fa-IR').format(Number(value || 0));

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || (!form.action.includes('/quick-update') && !form.action.includes('/toggle-disabled'))) return;

    event.preventDefault();
    const submitButton = form.querySelector('button[type="submit"], button:not([type])');
    if (submitButton?.disabled) return;
    if (submitButton) submitButton.disabled = true;

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: new FormData(form),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'عملیات انجام نشد؛ دوباره تلاش کنید.');

        const listingId = form.dataset.quickUpdateListing;
        const card = form.closest('article') || (listingId
            ? document.querySelector('[data-listing-card="' + CSS.escape(String(listingId)) + '"]')
            : null);
        if (form.action.includes('/quick-update')) {
            const priceNode = card?.querySelector('[data-listing-price]');
            if (priceNode) priceNode.textContent = data.price_on_request ? 'تماس بگیرید' : formatDashboardPrice(data.price) + ' تومان';
            form.querySelector('input[name="price"]')?.setAttribute('value', data.price ?? '');
            form.closest('[role="dialog"]')?.querySelector('[data-modal-hide]')?.click();
            showDashboardNotification('آگهی به‌روزرسانی شد', data.message || 'قیمت آگهی ذخیره شد.', 'success');
        } else {
            const toggleButton = form.querySelector('button');
            if (toggleButton) toggleButton.textContent = data.is_user_disabled ? 'فعال‌سازی' : 'غیرفعال‌کردن';
            const statusNode = card?.querySelector('h2')?.parentElement?.querySelector('span');
            if (statusNode) statusNode.textContent = data.is_user_disabled ? 'غیرفعال' : 'فعال';
            showDashboardNotification('وضعیت آگهی تغییر کرد', data.message || '', 'success');
        }
    } catch (error) {
        showDashboardNotification('خطا در عملیات', error.message || 'عملیات انجام نشد؛ دوباره تلاش کنید.', 'error');
    } finally {
        if (submitButton) submitButton.disabled = false;
    }
});

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || !form.action.includes('/dashboard/listings/bulk')) return;

    event.preventDefault();
    const submitButton = form.querySelector('button[type="submit"], button:not([type])');
    if (submitButton?.disabled) return;
    if (submitButton) submitButton.disabled = true;

    const formData = new FormData(form);
    const requestedAction = String(formData.get('action') || '');
    if (requestedAction === 'delete' && !window.confirm('آگهی‌های انتخاب‌شده حذف شوند؟ این عملیات قابل بازگشت نیست.')) {
        if (submitButton) submitButton.disabled = false;
        return;
    }

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: formData,
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'عملیات گروهی انجام نشد؛ دوباره تلاش کنید.');

        const listingIds = (data.listing_ids || []).map((id) => String(id));
        listingIds.forEach((id) => {
            const checkbox = document.querySelector('input[name="listing_ids[]"][value="' + CSS.escape(id) + '"]');
            const card = checkbox?.closest('article');
            if (!card) return;

            if (data.action === 'delete') {
                card.remove();
                return;
            }

            if (data.action === 'price' || data.action === 'contact_price') {
                const priceNode = card.querySelector('[data-listing-price]');
                const priceState = data.prices?.[id];
                if (priceNode) {
                    priceNode.textContent = data.action === 'contact_price' || priceState?.price_on_request
                        ? 'تماس بگیرید'
                        : formatDashboardPrice(priceState?.price ?? data.price) + ' تومان';
                }
            }

            if (data.action === 'disable' || data.action === 'enable') {
                const statusNode = card.querySelector('h2')?.parentElement?.querySelector('span');
                const toggleButton = card.querySelector('form[action*="/toggle-disabled"] button');
                if (statusNode) statusNode.textContent = data.action === 'disable' ? 'غیرفعال' : 'فعال';
                if (toggleButton) toggleButton.textContent = data.action === 'disable' ? 'فعال‌سازی' : 'غیرفعال‌کردن';
            }

            if (data.action === 'sold') {
                const statusNode = card.querySelector('h2')?.parentElement?.querySelector('span');
                const statusForm = card.querySelector('[data-listing-status-form]');
                const restoreAction = statusForm?.dataset.restoreAction;
                if (statusNode) statusNode.textContent = 'فروخته‌شده';
                if (statusForm && restoreAction) {
                    statusForm.action = restoreAction;
                    const statusButton = statusForm.querySelector('button');
                    if (statusButton) statusButton.textContent = 'بازگردانی به منتشرشده';
                }
            }
        });

        form.querySelector('[data-modal-hide]')?.click();
        window.dispatchEvent(new CustomEvent('dashboard-bulk-complete'));
        showDashboardNotification('عملیات گروهی انجام شد', data.message || '', 'success');
    } catch (error) {
        showDashboardNotification('خطا در عملیات گروهی', error.message || 'عملیات انجام نشد؛ دوباره تلاش کنید.', 'error');
    } finally {
        if (submitButton) submitButton.disabled = false;
    }
});

window.dashboardBulkActions = (visibleIds = [], matchingIds = []) => ({
    visibleIds,
    matchingIds,
    selectedIds: [],
    allMatching: false,

    init() {
        window.addEventListener('dashboard-bulk-complete', () => this.clearSelection());
    },

    toggleVisible(event) {
        this.allMatching = false;
        this.selectedIds = event.target.checked ? [...this.visibleIds] : [];
    },

    selectAllMatching() {
        this.allMatching = true;
        this.selectedIds = [...this.matchingIds];
    },

    clearSelection() {
        this.allMatching = false;
        this.selectedIds = [];
    },

    selectForPrice(id) {
        this.allMatching = false;
        this.selectedIds = [String(id)];
    },

    isVisibleSelected() {
        return this.visibleIds.length > 0 && this.visibleIds.every((id) => this.selectedIds.includes(id));
    },

    selectedOutsidePage() {
        return this.selectedIds.filter((id) => !this.visibleIds.includes(id));
    },
});

window.toastNotifications = () => ({
    visible: false,
    title: '',
    message: '',
    tone: 'info',
    timer: null,

    show(detail = {}) {
        this.title = detail.title || 'اعلان';
        this.message = detail.message || '';
        this.tone = detail.tone || 'info';
        this.visible = true;
        clearTimeout(this.timer);
        this.timer = window.setTimeout(() => { this.visible = false; }, 4500);
    },
});

const updateUnreadNotificationBadges = (count) => {
    document.querySelectorAll('[data-unread-notifications-badge]').forEach((badge) => {
        const value = Number(count) || 0;
        badge.textContent = value > 9 ? '۹+' : String(value).replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[digit]);
        badge.setAttribute('aria-label', `${value} اعلان خوانده‌نشده`);
        badge.classList.toggle('hidden', value === 0);
    });
};

const markNotificationReadInDom = (article) => {
    if (!article) return;
    article.classList.remove('border-primary/20', 'bg-primary-50');
    article.classList.add('border-slate-200', 'bg-white');
    const icon = article.querySelector('div.flex.items-start > span');
    icon?.classList.remove('bg-primary', 'text-white');
    icon?.classList.add('bg-slate-100', 'text-slate-400');
    article.querySelector('[data-notification-unread]')?.remove();
    article.querySelector('[data-notification-read]')?.remove();
};

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;

    const readAll = form.matches('[data-notifications-read-all]');
    const readOne = form.matches('[data-notification-read]');
    if (!readAll && !readOne) return;

    event.preventDefault();
    const button = form.querySelector('button[type="submit"], button:not([type])');
    if (button?.disabled) return;
    if (button) button.disabled = true;

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: new FormData(form),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'تغییر وضعیت اعلان انجام نشد؛ دوباره تلاش کنید.');

        if (readAll) {
            document.querySelectorAll('[data-notification-id]').forEach(markNotificationReadInDom);
            form.remove();
        } else {
            markNotificationReadInDom(form.closest('[data-notification-id]'));
        }

        updateUnreadNotificationBadges(data.unread_count);
        window.dispatchEvent(new CustomEvent('show-notification', { detail: { title: 'اعلان‌ها به‌روزرسانی شد', message: data.message, tone: 'success' } }));
    } catch (error) {
        window.dispatchEvent(new CustomEvent('show-notification', { detail: { title: 'خطا در عملیات اعلان', message: error.message || 'دوباره تلاش کنید.', tone: 'error' } }));
    } finally {
        if (button) button.disabled = false;
    }
});

window.initInfiniteListingFeeds = (root = document) => {
    root.querySelectorAll('[data-listing-feed][data-pagination-mode="infinite"]').forEach((feed) => {
        if (feed.dataset.infiniteReady === 'true') return;

        const sentinel = feed.querySelector('[data-infinite-sentinel]');
        const skeleton = feed.querySelector('[data-infinite-skeleton]');
        const items = feed.querySelector('[data-listing-items]');
        if (!sentinel || !items) return;

        const setSkeletonVisibility = (visible) => {
            if (!skeleton) return;
            skeleton.hidden = !visible;
            skeleton.classList.toggle('hidden', !visible);
        };

        setSkeletonVisibility(false);

        let loading = false;
        const loadMore = async () => {
            const nextPageUrl = feed.dataset.nextPageUrl;
            if (loading || !nextPageUrl) return;

            loading = true;
            feed.dataset.loading = 'true';
            setSkeletonVisibility(true);

            try {
                const url = new URL(nextPageUrl, window.location.href);
                url.searchParams.set('infinite', '1');
                const response = await fetch(url.toString(), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) throw new Error('Infinite listing request failed');
                const data = await response.json();

                if (data.html) items.insertAdjacentHTML('beforeend', data.html);
                feed.dataset.nextPageUrl = data.next_page_url || '';
                if (!data.next_page_url) {
                    observer.disconnect();
                    sentinel.remove();
                }
                window.refreshFlowbiteTooltips?.();
            } catch (error) {
                window.dispatchEvent(new CustomEvent('show-notification', {
                    detail: {
                        title: 'خطا در بارگذاری آگهی‌ها',
                        message: 'بارگذاری ادامه آگهی‌ها انجام نشد؛ دوباره تلاش کنید.',
                        tone: 'error',
                    },
                }));
            } finally {
                loading = false;
                feed.dataset.loading = 'false';
                setSkeletonVisibility(false);
            }
        };

        const observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) loadMore();
        }, { rootMargin: '500px 0px' });

        if (feed.dataset.nextPageUrl) observer.observe(sentinel);
        else sentinel.remove();
        feed.dataset.infiniteReady = 'true';
    });
};

window.initHorizontalDragScroll = (root = document) => {
    root.querySelectorAll('[data-drag-scroll]').forEach((scroller) => {
        if (scroller.dataset.dragScrollReady === 'true') return;

        let dragging = false;
        let dragged = false;
        let startX = 0;
        let startScrollLeft = 0;
        let pointerId = null;

        scroller.addEventListener('pointerdown', (event) => {
            if (event.pointerType !== 'mouse' || event.button !== 0) return;

            dragging = true;
            dragged = false;
            delete scroller.dataset.dragged;
            pointerId = event.pointerId;
            startX = event.clientX;
            startScrollLeft = scroller.scrollLeft;
            scroller.classList.remove('cursor-grab');
            scroller.classList.add('cursor-grabbing');
        });

        scroller.addEventListener('pointermove', (event) => {
            if (!dragging || event.pointerId !== pointerId) return;

            const distance = event.clientX - startX;
            if (Math.abs(distance) < 4) return;

            if (!dragged) scroller.setPointerCapture?.(pointerId);
            dragged = true;
            scroller.scrollLeft = startScrollLeft - distance;
            event.preventDefault();
        });

        const stopDragging = (event) => {
            if (!dragging || (event.pointerId !== undefined && event.pointerId !== pointerId)) return;

            dragging = false;
            scroller.classList.remove('cursor-grabbing');
            scroller.classList.add('cursor-grab');
            if (dragged) scroller.dataset.dragged = 'true';
            if (scroller.hasPointerCapture?.(pointerId)) scroller.releasePointerCapture(pointerId);
            pointerId = null;
        };

        scroller.addEventListener('pointerup', stopDragging);
        scroller.addEventListener('pointercancel', stopDragging);
        scroller.addEventListener('click', (event) => {
            if (scroller.dataset.dragged !== 'true') return;

            event.preventDefault();
            event.stopPropagation();
            delete scroller.dataset.dragged;
        }, true);

        scroller.dataset.dragScrollReady = 'true';
    });
};

Alpine.start();
window.initInfiniteListingFeeds();
window.initHorizontalDragScroll();

document.addEventListener('click', (event) => {
    const trackedElement = event.target.closest('[data-search-contact-event], [data-search-result-event]');
    if (!trackedElement || !trackedElement.dataset.searchId || !trackedElement.dataset.listingId) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    fetch(trackedElement.dataset.eventUrl, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf || '' },
        body: JSON.stringify({
            event: trackedElement.hasAttribute('data-search-contact-event') ? 'seller_contact_clicked' : 'search_result_clicked',
            search_id: trackedElement.dataset.searchId,
            listing_id: trackedElement.dataset.listingId,
        }),
    }).catch(() => {});
});
