import { createClient } from '@supabase/supabase-js';
import { vehicles as demoVehicles } from '../data/vehicles.js';

type Relation =
  | { name?: string | null; slug?: string | null }
  | Array<{ name?: string | null; slug?: string | null }>
  | null;

export type PublicVehicle = Record<string, any>;

type VehicleRow = Record<string, any> & {
  brand?: Relation;
  category?: Relation;
  price_visible?: boolean | null;
  gallery_json?: unknown;
  technical_specs?: unknown;
};

const supabaseUrl = import.meta.env.PUBLIC_SUPABASE_URL?.trim();

const supabaseKey =
  import.meta.env.PUBLIC_SUPABASE_ANON_KEY?.trim() ||
  import.meta.env.PUBLIC_SUPABASE_PUBLISHABLE_KEY?.trim() ||
  import.meta.env.PUBLIC_SUPABASE_KEY?.trim();

function isValidSupabaseUrl(value: string | undefined): value is string {
  if (!value) return false;

  try {
    const parsed = new URL(value);
    if (
      parsed.hostname.includes('your_project_ref') ||
      parsed.hostname.includes('example.com')
    ) {
      return false;
    }

    const isLocalHost = ['localhost', '127.0.0.1', '[::1]'].includes(
      parsed.hostname
    );

    return (
      (parsed.protocol === 'https:' ||
        (parsed.protocol === 'http:' && isLocalHost)) &&
      parsed.pathname === '/' &&
      !parsed.username &&
      !parsed.password &&
      !parsed.search &&
      !parsed.hash
    );
  } catch {
    return false;
  }
}

// Never allow privileged Supabase keys in public environment variables.
function isPrivilegedKey(value: string | undefined): boolean {
  if (!value) return false;
  if (value.startsWith('sb_secret_')) return true;

  const payload = value.split('.')[1];
  if (!payload) return false;

  try {
    const normalized = payload.replace(/-/g, '+').replace(/_/g, '/');
    const decoded = JSON.parse(
      atob(normalized.padEnd(Math.ceil(normalized.length / 4) * 4, '='))
    );

    return decoded?.role === 'service_role';
  } catch {
    return false;
  }
}

const validUrl = isValidSupabaseUrl(supabaseUrl);
const safePublicKey = !!supabaseKey && !isPrivilegedKey(supabaseKey);

if (supabaseKey && !safePublicKey) {
  console.error(
    '[Negin Khodro] A privileged Supabase key was supplied to a PUBLIC_ variable and has been rejected.'
  );
}

const db =
  validUrl && supabaseUrl && safePublicKey && supabaseKey
    ? createClient(supabaseUrl, supabaseKey, {
        auth: {
          persistSession: false,
          autoRefreshToken: false,
          detectSessionInUrl: false,
        },
        global: {
          fetch: (input: RequestInfo | URL, init: RequestInit = {}) =>
            fetch(input, {
              ...init,
              signal:
                init.signal ||
                (typeof AbortSignal !== 'undefined' && typeof AbortSignal.timeout === 'function'
                  ? AbortSignal.timeout(7_000)
                  : undefined),
            }),
        },
      })
    : null;

const INVENTORY_FRESH_TTL_MS = 120_000;
const INVENTORY_STALE_TTL_MS = 1_800_000;
const INVENTORY_STORAGE_KEY = 'negin-khodro-public-inventory-v2';

let cachedInventory: ReturnType<typeof mapVehicle>[] | null = null;
let inventoryCacheUntil = 0;
let inventoryRequest: Promise<ReturnType<typeof mapVehicle>[]> | null = null;
let phpApiAvailable: boolean | null = null;

function canUsePhpProxy(): boolean {
  if (typeof window === 'undefined' || import.meta.env.DEV) return false;
  if (phpApiAvailable === false) return false;
  return /^https?:$/.test(window.location.protocol);
}

async function fetchJsonWithTimeout(url: string, timeoutMs = 4_500): Promise<unknown> {
  const signal =
    typeof AbortSignal !== 'undefined' && typeof AbortSignal.timeout === 'function'
      ? AbortSignal.timeout(timeoutMs)
      : undefined;
  const response = await fetch(url, {
    headers: { Accept: 'application/json' },
    signal,
  });
  const contentType = response.headers.get('content-type') || '';
  if (!response.ok || !contentType.includes('application/json')) {
    if (response.status === 404 || response.status === 405 || contentType.includes('text/html')) {
      phpApiAvailable = false;
    }
    throw new Error(`HTTP ${response.status}`);
  }
  phpApiAvailable = true;
  return response.json();
}

function readStoredInventory(): { vehicles: ReturnType<typeof mapVehicle>[]; fresh: boolean } | null {
  if (typeof window === 'undefined') return null;
  try {
    const raw = window.localStorage.getItem(INVENTORY_STORAGE_KEY);
    if (!raw) return null;
    const value = JSON.parse(raw) as { savedAt: number; vehicles: ReturnType<typeof mapVehicle>[] };
    if (!value || !Array.isArray(value.vehicles) || !Number.isFinite(value.savedAt)) return null;
    const age = Date.now() - value.savedAt;
    if (age > INVENTORY_STALE_TTL_MS) return null;
    return { vehicles: value.vehicles, fresh: age < INVENTORY_FRESH_TTL_MS };
  } catch {
    return null;
  }
}

function writeStoredInventory(vehicles: ReturnType<typeof mapVehicle>[]) {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(INVENTORY_STORAGE_KEY, JSON.stringify({
      savedAt: Date.now(),
      vehicles,
    }));
  } catch {
    // Private browsing or full storage should not block inventory loading.
  }
}

/** Clear cached public inventory (used by AdminPanel after mutations). */
export function clearPublicVehicleCache(): void {
  cachedInventory = null;
  inventoryCacheUntil = 0;
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.removeItem(INVENTORY_STORAGE_KEY);
  } catch {
    // Ignore storage access errors.
  }
}

/** Synchronous cache lookup for instant 0ms paint before background revalidation. */
export function readCachedVehiclesSync(): PublicVehicle[] | null {
  if (cachedInventory && cachedInventory.length) return cachedInventory;
  if (!db && import.meta.env.DEV) return null;
  const stored = readStoredInventory();
  if (stored?.vehicles?.length) {
    cachedInventory = stored.vehicles;
    if (stored.fresh) inventoryCacheUntil = Date.now() + INVENTORY_FRESH_TTL_MS;
    return stored.vehicles;
  }
  return null;
}

/** Lean projection for homepage & /vehicles/ cards — excludes heavy descriptions, gallery JSON, and specs. */
const PUBLIC_VEHICLE_CARD_SELECT = [
  'id',
  'slug',
  'brand_id',
  'category_id',
  'name',
  'model',
  'trim',
  'year',
  'price',
  'price_visible',
  'mileage',
  'fuel_type',
  'transmission',
  'drivetrain',
  'condition',
  'status',
  'main_image',
  'featured',
  'show_on_home',
  'sort_order',
  'exterior_color',
  'image_alt',
  'created_at',
  'updated_at',
  'brand:brands(name,slug)',
  'category:categories(name,slug)',
].join(',');

/** Full projection used only on single-vehicle detail pages. */
const PUBLIC_VEHICLE_DETAIL_SELECT = [
  PUBLIC_VEHICLE_CARD_SELECT,
  'interior_color',
  'description',
  'gallery_json',
  'engine_cc',
  'power_hp',
  'technical_specs',
  'seo_title',
  'meta_description',
].join(',');

const statusLabels: Record<string, string> = {
  available: 'موجود',
  reserved: 'رزرو شده',
  sold: 'فروخته شده',
  unavailable: 'ناموجود',
};

const conditionLabels: Record<string, string> = {
  new: 'نو',
  used: 'کارکرده',
};

function firstRelation(value: Relation | undefined) {
  return Array.isArray(value) ? value[0] : value;
}

function safeMediaUrl(
  value: unknown,
  fallback = '/images/vehicle-placeholder.webp'
): string {
  if (typeof value !== 'string' || !value.trim()) return fallback;

  const candidate = value.trim();

  if (
    candidate.startsWith('/') &&
    !candidate.startsWith('//') &&
    !candidate.includes('\\')
  ) {
    return candidate;
  }

  try {
    const url = new URL(candidate);
    return url.protocol === 'https:' ? url.href : fallback;
  } catch {
    return fallback;
  }
}

export function mapVehicle(row: VehicleRow): PublicVehicle {
  const brand = firstRelation(row.brand);
  const category = firstRelation(row.category);
  const priceVisible = row.price_visible !== false;

  const gallery = Array.isArray(row.gallery_json)
    ? row.gallery_json
        .map((item) => safeMediaUrl(item, ''))
        .filter(Boolean)
    : [];

  return {
    ...row,

    // Hidden prices must never reach public UI or browser filters.
    price: priceVisible ? Number(row.price || 0) : null,
    price_visible: priceVisible,

    brand: brand?.name || 'بدون برند',
    category: category?.name || 'سایر',
    brandSlug: brand?.slug || '',
    categorySlug: category?.slug || '',

    year: Number(row.year || 0),
    mileage:
      row.mileage === null || row.mileage === undefined || row.mileage === ''
        ? null
        : Number.isFinite(Number(row.mileage))
          ? Number(row.mileage)
          : null,

    fuel: row.fuel_type || '—',
    transmission: row.transmission || '—',
    drivetrain: row.drivetrain || '—',

    condition:
      conditionLabels[String(row.condition)] || row.condition || '—',

    status: statusLabels[String(row.status)] || row.status || '—',

    engine: row.engine_cc
      ? `${Number(row.engine_cc).toLocaleString('fa-IR')} سی‌سی`
      : '—',

    power: row.power_hp
      ? `${Number(row.power_hp).toLocaleString('fa-IR')} اسب بخار`
      : '—',

    color: row.exterior_color || '—',

    image: safeMediaUrl(row.main_image),
    image_alt:
      row.image_alt || `${row.name || ''} ${row.model || ''}`.trim(),

    badge: row.featured ? 'منتخب نگین' : '',

    description:
      row.description ||
      'برای دریافت اطلاعات بیشتر با مشاوران نگین خودرو تماس بگیرید.',

    gallery,
    technical_specs: Array.isArray(row.technical_specs)
      ? row.technical_specs
      : [],

    show_on_home: row.show_on_home === true,
  };
}

function mapDemoVehicle(vehicle: any) {
  return {
    ...vehicle,
    price_visible: true,
    image_alt: `${vehicle.name} ${vehicle.model}`,
    technical_specs: [],
    gallery: [],
    show_on_home: true,
    created_at: null,
    year: Number(vehicle.year || 0),
    mileage: Number(vehicle.mileage || 0),
  };
}

function formatErrorDetail(error: unknown): string {
  if (error instanceof Error) return error.message;
  if (error && typeof error === 'object') {
    const record = error as Record<string, unknown>;
    const parts = [record.message, record.details, record.hint, record.code]
      .filter((part): part is string => typeof part === 'string' && part.trim().length > 0);
    if (parts.length) return parts.join(' | ');
    try {
      return JSON.stringify(error);
    } catch {
      return 'Unknown error';
    }
  }
  return String(error);
}

function reportInventoryError(context: string, error: unknown, isFallback = false) {
  const detail = formatErrorDetail(error);
  const logger = isFallback ? console.warn : console.error;
  logger(`[Negin Khodro] ${context}: ${detail}`);
}

async function fetchPublicInventory() {
  // 1) Prefer same-origin cached PHP endpoint on ParsVDS (fast local cache, avoids slow/blocked direct routes).
  if (canUsePhpProxy()) {
    try {
      const data = await fetchJsonWithTimeout('/api/inventory.php', 4_000);
      if (Array.isArray(data)) {
        const vehicles = data.map((row) => mapVehicle(row as VehicleRow));
        cachedInventory = vehicles;
        inventoryCacheUntil = Date.now() + INVENTORY_FRESH_TTL_MS;
        writeStoredInventory(vehicles);
        return vehicles;
      }
    } catch {
      // Silently fall back to direct Supabase.
    }
  }

  if (!db) {
    if (import.meta.env.DEV) {
      return demoVehicles.map(mapDemoVehicle);
    }

    reportInventoryError(
      'Supabase is not configured',
      'Set PUBLIC_SUPABASE_URL and a public Supabase key in the hosting environment.'
    );

    inventoryCacheUntil = Date.now() + 5_000;
    return cachedInventory || [];
  }

  try {
    const { data, error } = await db
      .from('vehicles')
      .select(PUBLIC_VEHICLE_CARD_SELECT)
      .eq('status', 'available')
      .order('sort_order', { ascending: true })
      .order('created_at', { ascending: false });

    if (error) throw error;

    const vehicles = (data || []).map((row) =>
      mapVehicle(row as VehicleRow)
    );

    cachedInventory = vehicles;
    inventoryCacheUntil = Date.now() + INVENTORY_FRESH_TTL_MS;
    writeStoredInventory(vehicles);

    return vehicles;
  } catch (error) {
    const useDemoFallback = Boolean(import.meta.env.DEV && !cachedInventory);
    reportInventoryError(
      useDemoFallback
        ? 'Could not reach Supabase inventory; using local demo vehicles'
        : 'Could not load public inventory',
      error,
      useDemoFallback || Boolean(cachedInventory)
    );

    // Keep the last successful public catalogue during temporary outages.
    inventoryCacheUntil = Date.now() + 5_000;

    if (useDemoFallback) {
      return demoVehicles.map(mapDemoVehicle);
    }

    return cachedInventory || [];
  }
}

export async function getPublicVehicles(options?: { forceRefresh?: boolean }) {
  if (!options?.forceRefresh && cachedInventory && Date.now() < inventoryCacheUntil) {
    return cachedInventory;
  }

  if (!options?.forceRefresh && !cachedInventory) {
    const stored = readStoredInventory();
    if (stored?.fresh) {
      cachedInventory = stored.vehicles;
      inventoryCacheUntil = Date.now() + INVENTORY_FRESH_TTL_MS;
      return stored.vehicles;
    }
  }

  // Reuse an in-flight request instead of sending duplicate queries.
  if (inventoryRequest) {
    return inventoryRequest;
  }

  inventoryRequest = fetchPublicInventory().finally(() => {
    inventoryRequest = null;
  });

  return inventoryRequest;
}

/** Lightweight related-vehicles loader: uses cache first, otherwise queries only up to `limit` cards. */
export async function getRelatedVehicles(
  vehicle: PublicVehicle,
  limit = 3
): Promise<PublicVehicle[]> {
  const cached = readCachedVehiclesSync();
  if (cached?.length) {
    return cached
      .filter((item) => item.brand === vehicle.brand && item.slug !== vehicle.slug)
      .slice(0, limit);
  }

  if (!db && import.meta.env.DEV) {
    return demoVehicles
      .map(mapDemoVehicle)
      .filter((item) => item.brand === vehicle.brand && item.slug !== vehicle.slug)
      .slice(0, limit);
  }

  if (db && vehicle.brand_id) {
    try {
      const { data, error } = await db
        .from('vehicles')
        .select(PUBLIC_VEHICLE_CARD_SELECT)
        .eq('status', 'available')
        .eq('brand_id', vehicle.brand_id)
        .neq('slug', vehicle.slug)
        .order('sort_order', { ascending: true })
        .order('created_at', { ascending: false })
        .limit(limit);

      if (!error && Array.isArray(data)) {
        return data.map((row) => mapVehicle(row as VehicleRow));
      }
    } catch {
      // Fall back to cached/full inventory silently.
    }
  }

  try {
    const all = await getPublicVehicles();
    return all
      .filter((item) => item.brand === vehicle.brand && item.slug !== vehicle.slug)
      .slice(0, limit);
  } catch {
    return [];
  }
}

/** Fetch one currently available vehicle via same-origin PHP cache (on ParsVDS) or directly from Supabase. */
export async function getPublicVehicleBySlug(slug: string): Promise<PublicVehicle | null> {
  const normalizedSlug = slug.trim();
  if (!normalizedSlug) return null;

  if (canUsePhpProxy()) {
    try {
      const data = await fetchJsonWithTimeout(
        `/api/vehicle.php?slug=${encodeURIComponent(normalizedSlug)}`,
        4_500
      );
      if (data === null) return null;
      if (data && typeof data === 'object' && !Array.isArray(data)) {
        return mapVehicle(data as VehicleRow);
      }
    } catch {
      // Fall back to direct Supabase.
    }
  }

  if (!db) {
    if (import.meta.env.DEV) {
      const demo = demoVehicles.find((item) => item.slug === normalizedSlug);
      return demo ? mapDemoVehicle(demo) : null;
    }
    return null;
  }

  try {
    const { data, error } = await db
      .from('vehicles')
      .select(PUBLIC_VEHICLE_DETAIL_SELECT)
      .eq('slug', normalizedSlug)
      .eq('status', 'available')
      .maybeSingle();

    if (error) throw error;
    return data ? mapVehicle(data as VehicleRow) : null;
  } catch (error) {
    if (import.meta.env.DEV) {
      const demo = demoVehicles.find((item) => item.slug === normalizedSlug);
      if (demo) {
        reportInventoryError('Could not reach Supabase vehicle detail; using local demo vehicle', error, true);
        return mapDemoVehicle(demo);
      }
    }
    throw error;
  }
}

export function formatVehiclePrice(
  price: number | null | undefined,
  visible = true
) {
  if (!visible || !price) {
    return 'استعلام قیمت';
  }

  return new Intl.NumberFormat('fa-IR').format(price);
}
