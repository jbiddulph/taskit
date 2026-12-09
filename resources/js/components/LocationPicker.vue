<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import 'mapbox-gl/dist/mapbox-gl.css';
import Icon from '@/components/Icon.vue';
import { DEFAULT_MAP_CENTER, DEFAULT_MAP_ZOOM, hasMapbox } from '@/services/mapboxClient';
import { mapboxApi } from '@/services/mapboxApi';
import { useMapboxMap } from '@/composables/useMapboxMap';
import { useI18n } from 'vue-i18n';
import mapboxgl from 'mapbox-gl';

const { t } = useI18n();

export interface LocationValue {
    location_name: string | null;
    location_address: string | null;
    latitude: number | null;
    longitude: number | null;
}

interface Props {
    modelValue: LocationValue;
    disabled?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    disabled: false,
});

const emit = defineEmits<{
    'update:modelValue': [value: LocationValue];
}>();

const mapContainer = ref<HTMLDivElement | null>(null);
const mapError = ref<string | null>(null);

let marker: mapboxgl.Marker | null = null;

const hasCoordinates = computed(
    () => props.modelValue.latitude != null && props.modelValue.longitude != null,
);

const hasLocation = computed(() => hasCoordinates.value || Boolean(props.modelValue.location_address || props.modelValue.location_name));

const emptyLocation = (): LocationValue => ({
    location_name: null,
    location_address: null,
    latitude: null,
    longitude: null,
});

const updateLocation = (location: Partial<LocationValue>) => {
    emit('update:modelValue', {
        ...props.modelValue,
        ...location,
    });
};

const placeMarker = (longitude: number, latitude: number) => {
    const map = getMap();
    if (!map) return;
    if (!marker) {
        marker = new mapboxgl.Marker({ color: '#2563eb' })
            .setLngLat([longitude, latitude])
            .addTo(map);
    } else {
        marker.setLngLat([longitude, latitude]);
    }
    map.flyTo({ center: [longitude, latitude], zoom: 14 });
};

const { mapReady, getMap, scheduleMapInit } = useMapboxMap(
    mapContainer,
    () => ({
        style: 'mapbox://styles/mapbox/streets-v12',
        center:
            props.modelValue.longitude != null && props.modelValue.latitude != null
                ? [props.modelValue.longitude, props.modelValue.latitude]
                : DEFAULT_MAP_CENTER,
        zoom: hasCoordinates.value ? 13 : DEFAULT_MAP_ZOOM,
    }),
    (map) => {
        map.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'top-right');
        if (hasCoordinates.value) {
            placeMarker(props.modelValue.longitude as number, props.modelValue.latitude as number);
        }
        map.on('click', async (event) => {
            if (props.disabled) return;
            const { lng, lat } = event.lngLat;
            placeMarker(lng, lat);

            try {
                const result = await mapboxApi.reverseGeocode(lat, lng);
                updateLocation({
                    latitude: lat,
                    longitude: lng,
                    location_name: result?.location_name ?? t('map.selected_location'),
                    location_address: result?.location_address ?? `${lat.toFixed(5)}, ${lng.toFixed(5)}`,
                });
            } catch {
                updateLocation({
                    latitude: lat,
                    longitude: lng,
                    location_name: t('map.selected_location'),
                    location_address: `${lat.toFixed(5)}, ${lng.toFixed(5)}`,
                });
            }
        });
    },
);

const addressResults = ref<Awaited<ReturnType<typeof mapboxApi.geocode>>>([]);
const searching = ref(false);
const searchMessage = ref('');
let searchSequence = 0;
const changeAddress = (event: Event) => {
    searchSequence++;
    searching.value = false;
    addressResults.value = [];
    searchMessage.value = '';
    updateLocation({ location_address: (event.target as HTMLInputElement).value || null, location_name: null, latitude: null, longitude: null });
    marker?.remove();
    marker = null;
};
const findAddress = async () => {
    const query = props.modelValue.location_address?.trim();
    if (!query || props.disabled) return;
    const sequence = ++searchSequence;
    searching.value = true;
    searchMessage.value = '';
    addressResults.value = [];
    try {
        const results = await mapboxApi.geocode(query);
        if (sequence !== searchSequence) return;
        addressResults.value = results;
        if (!results.length) searchMessage.value = 'No map matches. You can still save the address.';
    } catch {
        if (sequence === searchSequence) searchMessage.value = 'Map search unavailable. You can still save the address.';
    } finally {
        if (sequence === searchSequence) searching.value = false;
    }
};
const selectAddress = (result: LocationValue) => {
    searchSequence++;
    searching.value = false;
    addressResults.value = [];
    updateLocation(result);
};

const clearLocation = () => {
    searchSequence++;
    searching.value = false;
    addressResults.value = [];
    searchMessage.value = '';
    updateLocation(emptyLocation());
    marker?.remove();
    marker = null;
};

watch(
    () => [props.modelValue.latitude, props.modelValue.longitude],
    ([latitude, longitude]) => {
        if (getMap() && latitude != null && longitude != null) {
            placeMarker(longitude as number, latitude as number);
        } else {
            marker?.remove();
            marker = null;
        }
    },
);

onMounted(async () => {
    if (!hasMapbox()) {
        mapError.value = t('map.not_configured');
        return;
    }

    await scheduleMapInit();
});

onUnmounted(() => {
    marker?.remove();
    marker = null;
});
</script>

<template>
    <div class="space-y-2">
        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
            {{ t('map.location') }}
        </label>

        <div class="flex gap-2">
            <input
                type="text"
                aria-label="Address"
                placeholder="Enter an address or postcode"
                maxlength="500"
                :value="modelValue.location_address ?? ''"
                :disabled="disabled"
                class="min-w-0 flex-1 rounded-md border border-gray-300 bg-transparent px-3 py-2 text-sm dark:border-gray-600"
                @input="changeAddress"
                @keydown.enter.prevent="findAddress"
            />
            <button v-if="!disabled" type="button" :disabled="searching || !modelValue.location_address?.trim()" class="rounded-md border px-3 py-2 text-sm disabled:opacity-50" @click="findAddress">
                {{ searching ? 'Searching…' : 'Find on map' }}
            </button>
        </div>
        <p v-if="searchMessage" role="status" class="text-xs text-gray-500">{{ searchMessage }}</p>
        <div v-if="addressResults.length" class="space-y-1">
            <button v-for="(result, index) in addressResults" :key="index" type="button" class="block w-full rounded border px-3 py-2 text-left text-sm" @click="selectAddress(result)">
                {{ result.location_address || result.location_name }}
            </button>
        </div>

        <div v-if="mapError" class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
            {{ mapError }}
        </div>

        <template v-else>
            <div
                ref="mapContainer"
                class="location-picker-map h-44 w-full overflow-hidden rounded-md border border-gray-200 dark:border-gray-700"
                :class="{ 'opacity-60': !mapReady }"
            />

        </template>

            <div
                v-if="hasLocation"
                class="flex items-start justify-between gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900/40"
            >
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 font-medium text-gray-900 dark:text-gray-100">
                        <Icon name="MapPin" class="h-4 w-4 shrink-0 text-blue-600" />
                        <span class="truncate">{{ modelValue.location_name || t('map.selected_location') }}</span>
                    </div>
                    <p v-if="modelValue.location_address" class="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">
                        {{ modelValue.location_address }}
                    </p>
                </div>
                <button
                    v-if="!disabled"
                    type="button"
                    class="shrink-0 text-xs text-red-600 hover:text-red-700 dark:text-red-400"
                    @click="clearLocation"
                >
                    {{ t('map.clear_location') }}
                </button>
            </div>

            <p v-if="!mapError" class="text-xs text-gray-500 dark:text-gray-400">{{ t('map.click_hint') }}</p>
    </div>
</template>

<style scoped>
.location-picker-map {
    position: relative;
    overflow: hidden;
}

.location-picker-map :deep(.mapboxgl-map) {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
}
</style>
