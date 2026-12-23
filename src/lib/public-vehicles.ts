export type PublicVehicle = Record<string, any>;

const INVENTORY_CACHE_TTL_MS = 60_000;
const INVENTORY_STORAGE_KEY = 'negin-khodro-public-inventory-v2';

let cachedInventory: PublicVehicle[] | null = null;
let inventoryCacheUntil = 0;
let inventoryRequest: Promise<PublicVehicle[]> | null = null;

function isBrowser(): boolean {
  return typeof window !== 'undefined';
}

function readSessionInventory(): PublicVehicle[] | null {
  if (!isBrowser()) return null;
  try {
    const raw = window.sessionStorage.getItem(INVENTORY_STORAGE_KEY);
    if (!raw) return null;
    const value = JSON.parse(raw) as { expires: number; vehicles: PublicVehicle[] };
    if (!value || Date.now() >= value.expires || !Array.isArray(value.vehicles)) return null;
    return value.vehicles;
  } catch {
    return null;
  }
}

function writeSessionInventory(vehicles: PublicVehicle[]) {
  if (!isBrowser()) return;
  try {
    window.sessionStorage.setItem(INVENTORY_STORAGE_KEY, JSON.stringify({
      expires: Date.now() + INVENTORY_CACHE_TTL_MS,
      vehicles,
    }));
  } catch {
    // Private browsing or full storage must not block inventory loading.
  }
}

async function fetchJson(url: string, signal?: AbortSignal): Promise<any> {
  const response = await fetch(url, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
    signal: signal || AbortSignal.timeout(10_000),
  });
  const data = await response.json().catch(() => null);
  if (!response.ok) {
    const error = new Error(data?.error || `Request failed (${response.status})`);
    (error as any).status = response.status;
    throw error;
  }
  return data;
}

async function fetchPublicInventory(): Promise<PublicVehicle[]> {
  // During static build there is no browser and no need to query the database.
  if (!isBrowser()) return [];

  try {
    const data = await fetchJson('/api/public/vehicles');
    const vehicles = Array.isArray(data?.vehicles) ? (data.vehicles as PublicVehicle[]) : [];
    cachedInventory = vehicles;
    inventoryCacheUntil = Date.now() + INVENTORY_CACHE_TTL_MS;
    writeSessionInventory(vehicles);
    return vehicles;
  } catch (error) {
    console.error('[Negin Khodro] Could not load public inventory:', error);
    inventoryCacheUntil = Date.now() + 5_000;
    return cachedInventory || [];
  }
}

export async function getPublicVehicles(): Promise<PublicVehicle[]> {
  if (!isBrowser()) return [];

  if (cachedInventory && Date.now() < inventoryCacheUntil) {
    return cachedInventory;
  }

  if (!cachedInventory) {
    const sessionInventory = readSessionInventory();
    if (sessionInventory) {
      cachedInventory = sessionInventory;
      inventoryCacheUntil = Date.now() + INVENTORY_CACHE_TTL_MS;
      return sessionInventory;
    }
  }

  if (inventoryRequest) {
    return inventoryRequest;
  }

  inventoryRequest = fetchPublicInventory().finally(() => {
    inventoryRequest = null;
  });

  return inventoryRequest;
}

/** Fetch one currently available vehicle from the PHP API. */
export async function getPublicVehicleBySlug(slug: string): Promise<PublicVehicle | null> {
  if (!isBrowser()) return null;
  const normalizedSlug = slug.trim();
  if (!normalizedSlug) return null;

  try {
    const data = await fetchJson(`/api/public/vehicles/${encodeURIComponent(normalizedSlug)}`);
    return data?.vehicle && typeof data.vehicle === 'object' ? data.vehicle : null;
  } catch (error: any) {
    if (error?.status === 404) return null;
    throw error;
  }
}

export function formatVehiclePrice(price: number | null | undefined, visible = true) {
  if (!visible || !price) {
    return 'استعلام قیمت';
  }
  return new Intl.NumberFormat('fa-IR').format(price);
}
