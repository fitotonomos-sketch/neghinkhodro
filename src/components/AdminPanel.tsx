
import { useEffect, useMemo, useState } from 'react'
import { supabase } from '../lib/supabase'
import { clearPublicVehicleCache } from '../lib/public-vehicles'

type Row = Record<string, any>

const vehicleDefaults: Row = {
  name: '', model: '', trim: '', year: '', price: '', price_visible: true,
  engine_cc: '', power_hp: '', fuel_type: '', transmission: '', drivetrain: '',
  mileage: '', exterior_color: '', interior_color: '', condition: 'used',
  status: 'available', description: '', brand_id: '', category_id: '',
  featured: false, show_on_home: false, sort_order: 0, seo_title: '',
  meta_description: '', image_alt: '', main_image: '', gallery_json: [], technical_specs: [], slug: ''
}

const parseOptionalNumber = (value: unknown): number | null => {
  if (value === '' || value === null || value === undefined) return null
  const num = Number(value)
  return Number.isFinite(num) ? num : null
}

const specsToText = (specs: unknown): string =>
  Array.isArray(specs)
    ? specs.map((x: Row) => `${x?.key ?? ''} | ${x?.value ?? ''}`).join('\n')
    : ''

const textToSpecs = (text: string): Array<{ key: string; value: string }> =>
  text
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line) => {
      const [key, ...value] = line.split('|')
      return { key: (key || '').trim(), value: value.join('|').trim() }
    })
    .filter((item) => item.key || item.value)

const BOOLEAN_SETTING_FIELDS = new Set(['whatsapp_enabled', 'guide_enabled'])

const states: Record<string, string> = {
  available: 'موجود',
  reserved: 'رزرو',
  sold: 'فروخته‌شده',
  unavailable: 'ناموجود'
}

const configFields: Record<string, [string, string][]> = {
  identity: [
    ['title', 'عنوان سایت'],
    ['tagline', 'شعار'],
    ['description', 'توضیحات پیش‌فرض']
  ],
  homepage: [
    ['hero_title', 'عنوان بنر'],
    ['hero_subtitle', 'زیرعنوان بنر'],
    ['hero_button', 'متن دکمه'],
    ['hero_link', 'لینک دکمه']
  ],
  contact: [
    ['phone', 'تلفن'],
    ['email', 'ایمیل'],
    ['address', 'نشانی'],
    ['hours', 'ساعات کاری'],
    ['whatsapp', 'شماره واتس‌اپ']
  ],
  social: [
    ['instagram', 'اینستاگرام'],
    ['telegram', 'تلگرام'],
    ['youtube', 'یوتیوب'],
    ['x', 'ایکس']
  ],
  footer: [
    ['description', 'متن پایین صفحه'],
    ['copyright', 'کپی‌رایت']
  ],
  floating: [
    ['whatsapp_enabled', 'نمایش واتس‌اپ'],
    ['whatsapp_message', 'متن واتس‌اپ'],
    ['guide_enabled', 'نمایش راهنما'],
    ['guide_link', 'لینک راهنمای خرید']
  ]
}

const normalizeSlug = (value: string) =>
  value
    .trim()
    .toLowerCase()
    .replace(/\.\.+/g, '-')
    .replace(/[^\p{L}\p{N}-]+/gu, '-')
    .replace(/-+/g, '-')
    .replace(/^-+|-+$/g, '')

const slug = (s: string) => {
  const base = normalizeSlug(s)
  const suffix = crypto.randomUUID().slice(0, 6)
  return base ? `${base}-${suffix}` : `vehicle-${suffix}`
}

export default function AdminPanel() {
  const [session, setSession] = useState<any>(null)
  const [loginEmail, setLoginEmail] = useState('')
  const [loginPassword, setLoginPassword] = useState('')
  const [notice, setNotice] = useState('')
  const [tab, setTab] = useState('dashboard')
  const [saving, setSaving] = useState(false)

  const [vehicles, setVehicles] = useState<Row[]>([])
  const [inquiries, setInquiries] = useState<Row[]>([])
  const [brands, setBrands] = useState<Row[]>([])
  const [categories, setCategories] = useState<Row[]>([])
  const [settings, setSettings] = useState<Row>({})
  const [draft, setDraft] = useState<Row>(vehicleDefaults)
  const [editing, setEditing] = useState<string | null>(null)
  const [selected, setSelected] = useState<string[]>([])
  const [search, setSearch] = useState('')
  const [filterStatus, setFilterStatus] = useState('')
  const [filterFeatured, setFilterFeatured] = useState('')
  const [inquiryFilter, setInquiryFilter] = useState('')
  const [brandName, setBrandName] = useState('')
  const [categoryName, setCategoryName] = useState('')
  const [currentPassword, setCurrentPassword] = useState('')
  const [nextPassword, setNextPassword] = useState('')
  const [accountEmail, setAccountEmail] = useState('')
  const [storageCount, setStorageCount] = useState(0)
  const [specsText, setSpecsText] = useState('')
  const [pendingConfirm, setPendingConfirm] = useState<{ label: string; run: () => Promise<void> } | null>(null)

  async function load() {
    if (!supabase) return

    try {
      const { data: userData, error: userError } = await supabase.auth.getUser()
      if (userError) throw userError

      const user = userData.user

      if (!user?.email) {
        setSession(null)
        return
      }

      const { data: admin, error: adminError } = await supabase
        .from('admins')
        .select('email')
        .eq('email', user.email.toLowerCase())
        .maybeSingle()

      if (adminError) {
        setSession(null)
        setNotice(`بررسی دسترسی مدیر ناموفق بود: ${adminError.message}`)
        return
      }

      if (!admin) {
        await supabase.auth.signOut()
        setSession(null)
        setNotice('این ایمیل در فهرست مدیران مجاز نیست.')
        return
      }

      const [v, i, b, c, s, files] = await Promise.all([
        supabase.from('vehicles').select('*').order('sort_order').order('created_at', { ascending: false }),
        supabase.from('inquiries').select('*').order('created_at', { ascending: false }).limit(500),
        supabase.from('brands').select('*').order('sort_order').order('name'),
        supabase.from('categories').select('*').order('sort_order').order('name'),
        supabase.from('settings').select('*'),
        supabase.storage.from('negin-uploads').list(user.id, { limit: 1000 })
      ])

      setVehicles(v.data || [])
      setInquiries(i.data || [])
      setBrands(b.data || [])
      setCategories(c.data || [])
      setSettings(Object.fromEntries((s.data || []).map(x => [x.key, x.value])))
      setStorageCount((files.data || []).reduce((n, x) => n + (x.metadata?.size || 0), 0))

      const failures = [v.error, i.error, b.error, c.error, s.error, files.error].filter(Boolean)

      setNotice(
        failures.length
          ? `بخشی از اطلاعات بارگذاری نشد: ${failures.map(x => x?.message).join(' | ')}`
          : ''
      )

      setSession(user)
      setAccountEmail(user.email)
    } catch (error) {
      console.error('[Negin Khodro] Admin panel load failed:', error)
      setNotice(`بارگذاری پنل مدیریت ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
    }
  }

  useEffect(() => {
    if (!supabase) {
      setNotice('اتصال Supabase تنظیم نشده است؛ متغیرهای محیطی سایت را بررسی کنید.')
      return
    }

    let mounted = true

    supabase.auth.getSession().then(({ data, error }) => {
      if (!mounted) return

      if (error) {
        setNotice(`بازیابی نشست ناموفق بود: ${error.message}`)
        return
      }

      if (data.session) void load()
    }).catch(error => {
      if (mounted) setNotice(`بازیابی نشست ناموفق بود: ${String(error)}`)
    })

    const {
      data: { subscription }
    } = supabase.auth.onAuthStateChange((_event, nextSession) => {
      // Supabase recommends leaving the auth callback before issuing another API request.
      window.setTimeout(() => {
        if (!mounted) return
        if (nextSession) void load()
        else setSession(null)
      }, 0)
    })

    return () => {
      mounted = false
      subscription.unsubscribe()
    }
  }, [])

  const available = vehicles.filter(x => x.status === 'available').length
  const reserved = vehicles.filter(x => x.status === 'reserved').length
  const sold = vehicles.filter(x => x.status === 'sold').length
  const pending = inquiries.filter(x => x.status === 'pending').length

  const filtered = useMemo(
    () => vehicles.filter(v =>
      (!search || `${v.name} ${v.model} ${v.trim}`.toLowerCase().includes(search.toLowerCase())) &&
      (!filterStatus || v.status === filterStatus) &&
      (!filterFeatured || (filterFeatured === 'featured' ? v.featured : v.show_on_home))
    ),
    [vehicles, search, filterStatus, filterFeatured]
  )

  const visibleInquiries = inquiries.filter(i => !inquiryFilter || i.status === inquiryFilter)

  async function login(e: React.FormEvent) {
    e.preventDefault()
    if (!supabase) return

    try {
      const { error } = await supabase.auth.signInWithPassword({
        email: loginEmail.trim().toLowerCase(),
        password: loginPassword
      })

      if (error) {
        setNotice('ورود انجام نشد؛ ایمیل تأییدشده و رمز عبور را بررسی کنید.')
        return
      }

      setLoginPassword('')
      await load()
    } catch (error) {
      setNotice(`ارتباط با Supabase برقرار نشد: ${error instanceof Error ? error.message : String(error)}`)
    }
  }

  function editVehicle(v: Row) {
    setDraft({
      ...vehicleDefaults,
      ...v,
      year: v.year ?? '',
      price: v.price ?? '',
      engine_cc: v.engine_cc ?? '',
      power_hp: v.power_hp ?? '',
      mileage: v.mileage ?? '',
      technical_specs: Array.isArray(v.technical_specs) ? v.technical_specs : [],
      gallery_json: Array.isArray(v.gallery_json) ? v.gallery_json : [],
      slug: v.slug || ''
    })
    setSpecsText(specsToText(v.technical_specs))
    setEditing(v.id)
    setTab('vehicle-form')
  }

  async function upload(file: File) {
    const allowed = /^image\/(jpeg|png|webp|x-icon|vnd\.microsoft\.icon)$/

    if (!supabase || !allowed.test(file.type) || file.size > 5 * 1024 * 1024) {
      setNotice('فقط تصویر JPG، PNG، WebP یا آیکن تا ۵ مگابایت مجاز است.')
      return null
    }

    try {
      const { data: userData, error: userError } = await supabase.auth.getUser()
      if (userError) throw userError

      const user = userData.user
      if (!user) {
        setNotice('نشست مدیر منقضی شده است؛ دوباره وارد شوید.')
        return null
      }

      let optimized: Blob = file
      let ext =
        file.type === 'image/x-icon' || file.type === 'image/vnd.microsoft.icon'
          ? 'ico'
          : (file.name.split('.').pop()?.toLowerCase() || 'jpg')

      if (file.type !== 'image/x-icon' && file.type !== 'image/vnd.microsoft.icon') {
        try {
          const bitmap = await createImageBitmap(file)
          const scale = Math.min(1, 1400 / bitmap.width, 1050 / bitmap.height)
          const canvas = document.createElement('canvas')

          canvas.width = Math.max(1, Math.round(bitmap.width * scale))
          canvas.height = Math.max(1, Math.round(bitmap.height * scale))

          const ctx = canvas.getContext('2d')

          if (ctx) {
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
            const webpBlob = await new Promise<Blob>((resolve, reject) =>
              canvas.toBlob(
                blob => blob ? resolve(blob) : reject(new Error('تصویر بهینه نشد.')),
                'image/webp',
                0.78
              )
            )
            if (webpBlob.type === 'image/webp' && (webpBlob.size < file.size || file.type !== 'image/webp')) {
              optimized = webpBlob
              ext = 'webp'
            }
          }

          bitmap.close()
        } catch (error) {
          console.warn('[Negin Khodro] Image optimization skipped:', error)
          optimized = file
        }
      }

      const path = `${user.id}/${crypto.randomUUID()}.${ext}`

      const { error } = await supabase.storage
        .from('negin-uploads')
        .upload(path, optimized, {
          contentType: optimized.type || file.type,
          upsert: false,
          cacheControl: '31536000'
        })

      if (error) throw error

      return supabase.storage.from('negin-uploads').getPublicUrl(path).data.publicUrl
    } catch (error) {
      setNotice(`بارگذاری تصویر ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
      return null
    }
  }

  async function saveVehicle(e: React.FormEvent) {
    e.preventDefault()
    if (!supabase) return

    if (!String(draft.name || '').trim()) {
      setNotice('نام خودرو را وارد کنید.')
      return
    }

    setSaving(true)

    try {
      const manualSlug = normalizeSlug(String(draft.slug || ''))
      const payload = {
        name: String(draft.name).trim(),
        slug: manualSlug || slug(draft.name),
        model: draft.model || '',
        trim: draft.trim || '',
        year: parseOptionalNumber(draft.year),
        price: parseOptionalNumber(draft.price),
        price_visible: draft.price_visible !== false,
        engine_cc: parseOptionalNumber(draft.engine_cc),
        power_hp: parseOptionalNumber(draft.power_hp),
        fuel_type: draft.fuel_type || '',
        transmission: draft.transmission || '',
        drivetrain: draft.drivetrain || '',
        mileage: parseOptionalNumber(draft.mileage),
        exterior_color: draft.exterior_color || '',
        interior_color: draft.interior_color || '',
        condition: draft.condition || 'used',
        status: draft.status || 'available',
        description: draft.description || '',
        brand_id: draft.brand_id || null,
        category_id: draft.category_id || null,
        featured: Boolean(draft.featured),
        show_on_home: Boolean(draft.show_on_home),
        sort_order: parseOptionalNumber(draft.sort_order) ?? 0,
        seo_title: draft.seo_title || '',
        meta_description: draft.meta_description || '',
        image_alt: draft.image_alt || '',
        main_image: draft.main_image || '',
        technical_specs: textToSpecs(specsText),
        gallery_json: Array.isArray(draft.gallery_json) ? draft.gallery_json : []
      }

      const result = editing
        ? await supabase.from('vehicles').update(payload).eq('id', editing)
        : await supabase.from('vehicles').insert(payload)

      if (result.error) throw result.error

      clearPublicVehicleCache()
      setNotice('خودرو با موفقیت ذخیره شد.')
      setDraft(vehicleDefaults)
      setSpecsText('')
      setEditing(null)
      await load()
      setTab('vehicles')
    } catch (error) {
      setNotice(`ذخیره خودرو ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
    } finally {
      setSaving(false)
    }
  }

  function removeVehicles(ids: string[]) {
    if (!supabase || !ids.length) return
    setPendingConfirm({
      label: `حذف ${ids.length} خودرو؟`,
      run: async () => {
        if (!supabase) return
        try {
          const { error } = await supabase.from('vehicles').delete().in('id', ids)
          if (error) throw error
          clearPublicVehicleCache()
          setNotice('حذف انجام شد.')
          setSelected([])
          await load()
        } catch (error) {
          setNotice(`حذف انجام نشد: ${error instanceof Error ? error.message : String(error)}`)
        }
      }
    })
  }

  // ذخیره تنظیمات هر بخش در ردیف متناظر جدول settings
  async function saveSetting(key: string) {
    if (!supabase) return

    setSaving(true)

    try {
      const { error } = await supabase
        .from('settings')
        .upsert(
          {
            key,
            value: settings[key] || {},
            updated_at: new Date().toISOString()
          },
          { onConflict: 'key' }
        )

      if (error) throw error

      try {
        localStorage.removeItem('negin-public-site-settings-v6')
      } catch {}
      setNotice('تنظیمات با موفقیت ذخیره شد.')
      await load()
    } catch (error) {
      console.error(`[Negin Khodro] Saving ${key} settings failed:`, error)
      setNotice(`ذخیره تنظیمات ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
    } finally {
      setSaving(false)
    }
  }

  async function saveAccount(e: React.FormEvent) {
    e.preventDefault()
    if (!supabase || !session?.email) return

    if (!currentPassword) {
      setNotice('برای تغییر رمز، رمز فعلی را وارد کنید.')
      return
    }

    try {
      const { error: verify } = await supabase.auth.signInWithPassword({
        email: session.email,
        password: currentPassword
      })

      if (verify) {
        setNotice('رمز فعلی نادرست است.')
        return
      }

      if (nextPassword.length < 8) {
        setNotice('رمز جدید باید حداقل ۸ نویسه باشد.')
        return
      }

      const { error } = await supabase.auth.updateUser({ password: nextPassword })
      setNotice(error?.message || 'رمز تغییر کرد.')
      if (!error) {
        setCurrentPassword('')
        setNextPassword('')
      }
    } catch (error) {
      setNotice(`تغییر رمز ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
    }
  }

  async function addTaxonomy(kind: 'brands' | 'categories') {
    if (!supabase) return

    const name = kind === 'brands' ? brandName : categoryName
    if (!name.trim()) return

    try {
      const { error } = await supabase.from(kind).insert({
        name: name.trim(),
        slug: slug(name)
      })

      setNotice(error?.message || 'ثبت شد.')

      if (!error) {
        if (kind === 'brands') setBrandName('')
        else setCategoryName('')
        await load()
      }
    } catch (error) {
      setNotice(`ثبت ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
    }
  }

  function removeTaxonomy(kind: 'brands' | 'categories', row: Row) {
    if (!supabase) return

    const field = kind === 'brands' ? 'brand_id' : 'category_id'

    if (vehicles.some(v => v[field] === row.id)) {
      setNotice('ابتدا خودروهای وابسته را به مورد دیگری منتقل کنید.')
      return
    }

    setPendingConfirm({
      label: `حذف «${row.name}»؟`,
      run: async () => {
        if (!supabase) return
        try {
          const { error } = await supabase.from(kind).delete().eq('id', row.id)
          setNotice(error?.message || 'حذف شد.')
          await load()
        } catch (error) {
          setNotice(`حذف ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
        }
      }
    })
  }

  async function updateInquiry(id: string, patch: Row) {
    if (!supabase) return

    try {
      const { error } = await supabase.from('inquiries').update(patch).eq('id', id)
      setNotice(error?.message || 'درخواست به‌روزرسانی شد.')
      await load()
    } catch (error) {
      setNotice(`به‌روزرسانی ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
    }
  }

  function removeInquiry(id: string) {
    if (!supabase) return
    setPendingConfirm({
      label: 'این درخواست برای همیشه حذف شود؟',
      run: async () => {
        if (!supabase) return
        try {
          const { error } = await supabase.from('inquiries').delete().eq('id', id)
          setNotice(error?.message || 'درخواست حذف شد.')
          if (!error) await load()
        } catch (error) {
          setNotice(`حذف ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
        }
      }
    })
  }

  async function updateVehicle(id: string, patch: Row) {
    if (!supabase) return

    try {
      const { error } = await supabase.from('vehicles').update(patch).eq('id', id)
      setNotice(error?.message || 'خودرو به‌روزرسانی شد.')
      await load()
    } catch (error) {
      setNotice(`به‌روزرسانی خودرو ناموفق بود: ${error instanceof Error ? error.message : String(error)}`)
    }
  }

  const uploadField = (key: string, label: string) => (
    <label className="wide">
      {label}
      <input
        type="file"
        accept="image/png,image/jpeg,image/webp"
        onChange={async e => {
          const input = e.currentTarget
          const file = input.files?.[0]
          if (!file) return

          const url = await upload(file)
          if (url) setDraft((d: Row) => ({ ...d, [key]: url }))
          input.value = ''
        }}
      />
      {draft[key] && (
        <span className="admin-image-preview">
          <img src={draft[key]} alt="پیش‌نمایش" width="130" loading="lazy" />
          <button
            type="button"
            className="text-link"
            onClick={() => setDraft((d: Row) => ({ ...d, [key]: '' }))}
          >
            حذف
          </button>
        </span>
      )}
    </label>
  )

  if (!session) {
    return (
      <main className="admin-shell">
        <div className="admin-login">
          <a href="/" className="admin-back">بازگشت به سایت</a>
          <p className="eyebrow">NEGIN KHODRO · MANAGEMENT</p>
          <h1>ورود مدیر</h1>
          <form onSubmit={login}>
            <label>
              ایمیل
              <input
                type="email"
                value={loginEmail}
                onChange={e => setLoginEmail(e.target.value)}
                autoComplete="username"
                required
              />
            </label>
            <label>
              رمز عبور
              <input
                type="password"
                value={loginPassword}
                onChange={e => setLoginPassword(e.target.value)}
                autoComplete="current-password"
                required
              />
            </label>
            <button className="button" disabled={!supabase}>ورود امن</button>
          </form>
          {notice && <p className="admin-notice" role="alert">{notice}</p>}
        </div>
      </main>
    )
  }

  const tabs = [
    ['dashboard', 'داشبورد'],
    ['vehicles', 'خودروها'],
    ['vehicle-form', editing ? 'ویرایش خودرو' : 'افزودن خودرو'],
    ['taxonomy', 'برندها و دسته‌ها'],
    ['inquiries', 'درخواست‌ها'],
    ['settings', 'تنظیمات سایت'],
    ['content', 'ویرایش محتوا'],
    ['account', 'حساب مدیر']
  ]

  return (
    <main className="admin-shell">
      <div className="admin-wrap">
        <header className="admin-top">
          <div>
            <p className="eyebrow">NEGIN KHODRO</p>
            <h1>مدیریت نمایشگاه</h1>
            <p>{session.email}</p>
          </div>
          <div>
            <a className="button button-outline" href="/">نمایش سایت</a>{' '}
            <button className="button button-outline" onClick={() => supabase?.auth.signOut()}>خروج</button>
          </div>
        </header>

        <nav className="admin-tabs">
          {tabs.map(([k, n]) => (
            <button
              key={k}
              className={tab === k ? 'active' : ''}
              onClick={() => {
                setTab(k)
                if (k === 'vehicle-form' && !editing) {
                  setDraft(vehicleDefaults)
                  setSpecsText('')
                }
              }}
            >
              {n}
            </button>
          ))}
        </nav>

        {notice && <p className="admin-notice" role="status">{notice}</p>}
        {pendingConfirm && (
          <div className="admin-notice admin-confirm" role="alertdialog" aria-label={pendingConfirm.label}>
            <span>{pendingConfirm.label}</span>
            <div className="admin-actions">
              <button
                type="button"
                className="button"
                onClick={async () => {
                  const task = pendingConfirm.run
                  setPendingConfirm(null)
                  await task()
                }}
              >
                حذف
              </button>
              <button
                type="button"
                className="button button-outline"
                onClick={() => setPendingConfirm(null)}
              >
                انصراف
              </button>
            </div>
          </div>
        )}

        {tab === 'dashboard' && (
          <section className="admin-card">
            <h2>خلاصه نمایشگاه</h2>
            <div className="admin-stats">
              {[
                ['کل خودروها', vehicles.length],
                ['موجود', available],
                ['رزرو', reserved],
                ['فروخته‌شده', sold],
                ['برندها', brands.length],
                ['دسته‌بندی‌ها', categories.length],
                ['درخواست‌های جدید', pending],
                ['کل درخواست‌ها', inquiries.length],
                ['حجم فایل‌های فهرست‌شده', `${(storageCount / 1024 / 1024).toFixed(1)} MB`]
              ].map(([l, n]) => (
                <div className="admin-stat" key={l}>
                  <strong>{n}</strong>
                  <span>{l}</span>
                </div>
              ))}
            </div>

            <div className="admin-actions">
              <button className="button" onClick={() => {
                setEditing(null)
                setDraft(vehicleDefaults)
                setSpecsText('')
                setTab('vehicle-form')
              }}>افزودن خودرو</button>
              <button className="button button-outline" onClick={() => setTab('taxonomy')}>افزودن برند</button>
              <button className="button button-outline" onClick={() => setTab('settings')}>ویرایش صفحه اصلی</button>
              <a className="button button-outline" href="/">مشاهده سایت</a>
            </div>

            <h3>آخرین درخواست‌ها</h3>
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr><th>نام</th><th>تلفن</th><th>پیام</th><th>وضعیت</th></tr>
                </thead>
                <tbody>
                  {inquiries.slice(0, 5).map(i => (
                    <tr key={i.id}>
                      <td>{i.name}</td>
                      <td>{i.phone}</td>
                      <td>{i.message}</td>
                      <td>{i.status === 'pending' ? 'در انتظار' : 'رسیدگی‌شده'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        )}

        {tab === 'vehicles' && (
          <section className="admin-card">
            <div className="admin-actions">
              <h2>فهرست خودروها ({filtered.length})</h2>
              <button className="button" onClick={() => {
                setEditing(null)
                setDraft(vehicleDefaults)
                setSpecsText('')
                setTab('vehicle-form')
              }}>افزودن خودرو</button>
              <button className="button button-outline" disabled={!selected.length} onClick={() => removeVehicles(selected)}>
                حذف انتخاب‌شده‌ها ({selected.length})
              </button>
            </div>

            <div className="admin-actions">
              <input placeholder="جست‌وجوی نام، مدل یا تیپ" value={search} onChange={e => setSearch(e.target.value)} />
              <select value={filterStatus} onChange={e => setFilterStatus(e.target.value)}>
                <option value="">همه وضعیت‌ها</option>
                {Object.entries(states).map(([v, n]) => <option value={v} key={v}>{n}</option>)}
              </select>
              <select value={filterFeatured} onChange={e => setFilterFeatured(e.target.value)}>
                <option value="">همه صفحه اصلی</option>
                <option value="featured">منتخب</option>
                <option value="home">نمایش در خانه</option>
              </select>
            </div>

            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>
                      <input
                        type="checkbox"
                        aria-label="انتخاب همه"
                        checked={filtered.length > 0 && filtered.every(v => selected.includes(v.id))}
                        onChange={e => setSelected(e.target.checked ? filtered.map(v => v.id) : [])}
                      />
                    </th>
                    <th>خودرو</th><th>برند</th><th>سال</th><th>وضعیت</th><th>ترتیب</th><th>عملیات</th>
                  </tr>
                </thead>
                <tbody>
                  {filtered.map(v => (
                    <tr key={v.id}>
                      <td>
                        <input
                          type="checkbox"
                          checked={selected.includes(v.id)}
                          onChange={e => setSelected(e.target.checked ? [...selected, v.id] : selected.filter(x => x !== v.id))}
                        />
                      </td>
                      <td>{v.name} {v.model}</td>
                      <td>{brands.find(b => b.id === v.brand_id)?.name || '—'}</td>
                      <td>{v.year || '—'}</td>
                      <td>
                        <select value={v.status} onChange={e => updateVehicle(v.id, { status: e.target.value })}>
                          {Object.entries(states).map(([k, n]) => <option key={k} value={k}>{n}</option>)}
                        </select>
                      </td>
                      <td>
                        <input
                          key={`${v.id}-${v.sort_order ?? 0}`}
                          type="number"
                          defaultValue={v.sort_order ?? 0}
                          onBlur={e => {
                            const nextOrder = Number(e.target.value)
                            if (Number.isFinite(nextOrder) && nextOrder !== Number(v.sort_order ?? 0)) {
                              void updateVehicle(v.id, { sort_order: nextOrder })
                            }
                          }}
                        />
                      </td>
                      <td>
                        <button className="text-link" onClick={() => editVehicle(v)}>ویرایش</button> ·{' '}
                        <button className="text-link" onClick={() => {
                          const copy = { ...v, id: undefined, slug: slug(v.name) }
                          delete copy.id
                          setDraft({
                            ...vehicleDefaults,
                            ...copy,
                            name: `${v.name} (کپی)`,
                            year: v.year ?? '',
                            price: v.price ?? '',
                            engine_cc: v.engine_cc ?? '',
                            power_hp: v.power_hp ?? '',
                            mileage: v.mileage ?? '',
                            gallery_json: Array.isArray(v.gallery_json) ? v.gallery_json : []
                          })
                          setSpecsText(specsToText(v.technical_specs))
                          setEditing(null)
                          setTab('vehicle-form')
                        }}>تکثیر</button> ·{' '}
                        <button className="text-link" onClick={() => removeVehicles([v.id])}>حذف</button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        )}

        {tab === 'vehicle-form' && (
          <section className="admin-card">
            <h2>{editing ? 'ویرایش خودرو' : 'ثبت خودرو'}</h2>
            <form className="admin-form" onSubmit={saveVehicle}>
              {[
                ['name', 'نام'], ['slug', 'slug'], ['model', 'مدل'], ['trim', 'تیپ'], ['year', 'سال'],
                ['price', 'قیمت'], ['engine_cc', 'حجم موتور (cc)'], ['power_hp', 'قدرت (اسب بخار)'],
                ['fuel_type', 'نوع سوخت'], ['transmission', 'گیربکس'], ['drivetrain', 'محور محرک'],
                ['mileage', 'کارکرد'], ['exterior_color', 'رنگ بیرونی'], ['interior_color', 'رنگ داخلی'],
                ['seo_title', 'عنوان SEO'], ['meta_description', 'توضیحات SEO'],
                ['image_alt', 'متن جایگزین تصویر'], ['sort_order', 'ترتیب نمایش']
              ].map(([k, l]) => (
                <label key={k}>
                  {l}
                  <input
                    value={draft[k] ?? ''}
                    type={['year', 'price', 'engine_cc', 'power_hp', 'mileage', 'sort_order'].includes(k) ? 'number' : 'text'}
                    min={['year', 'price', 'engine_cc', 'power_hp', 'mileage'].includes(k) ? 0 : undefined}
                    inputMode={['year', 'price', 'engine_cc', 'power_hp', 'mileage', 'sort_order'].includes(k) ? 'numeric' : undefined}
                    onChange={e => setDraft({ ...draft, [k]: e.target.value })}
                  />
                </label>
              ))}

              <label>
                برند
                <select value={draft.brand_id || ''} onChange={e => setDraft({ ...draft, brand_id: e.target.value })}>
                  <option value="">بدون برند</option>
                  {brands.map(x => <option key={x.id} value={x.id}>{x.name}</option>)}
                </select>
              </label>

              <label>
                دسته
                <select value={draft.category_id || ''} onChange={e => setDraft({ ...draft, category_id: e.target.value })}>
                  <option value="">بدون دسته</option>
                  {categories.map(x => <option key={x.id} value={x.id}>{x.name}</option>)}
                </select>
              </label>

              {[
                ['status', 'وضعیت', states],
                ['condition', 'نو/کارکرده', { new: 'نو', used: 'کارکرده' }]
              ].map(([k, l, opts]: any) => (
                <label key={k}>
                  {l}
                  <select value={draft[k]} onChange={e => setDraft({ ...draft, [k]: e.target.value })}>
                    {Object.entries(opts).map(([v, n]) => <option key={v} value={v}>{n as string}</option>)}
                  </select>
                </label>
              ))}

              <label className="wide">
                توضیحات
                <textarea value={draft.description || ''} onChange={e => setDraft({ ...draft, description: e.target.value })} />
              </label>

              {uploadField('main_image', 'تصویر اصلی')}

              <label className="wide">
                گالری تصاویر
                <input
                  type="file"
                  multiple
                  accept="image/png,image/jpeg,image/webp"
                  onChange={async e => {
                    const input = e.currentTarget
                    const list = await Promise.all(Array.from(input.files || []).map(upload))
                    setDraft((d: Row) => ({
                      ...d,
                      gallery_json: [...(d.gallery_json || []), ...list.filter(Boolean)]
                    }))
                    input.value = ''
                  }}
                />
                {(draft.gallery_json || []).map((url: string, i: number) => (
                  <span key={`${url}-${i}`} className="admin-image-preview">
                    <img src={url} alt="" width="65" loading="lazy" />
                    <button type="button" className="text-link" onClick={() => setDraft({
                      ...draft,
                      gallery_json: draft.gallery_json.filter((_: string, n: number) => n !== i)
                    })}>حذف</button>
                  </span>
                ))}
              </label>

              <label className="wide">
                مشخصات فنی (هر سطر: نام | مقدار)
                <textarea
                  value={specsText}
                  onChange={e => setSpecsText(e.target.value)}
                />
              </label>

              <label>
                <input type="checkbox" checked={draft.price_visible} onChange={e => setDraft({ ...draft, price_visible: e.target.checked })} />
                نمایش قیمت
              </label>
              <label>
                <input type="checkbox" checked={draft.featured} onChange={e => setDraft({ ...draft, featured: e.target.checked })} />
                خودروی منتخب
              </label>
              <label>
                <input type="checkbox" checked={draft.show_on_home} onChange={e => setDraft({ ...draft, show_on_home: e.target.checked })} />
                نمایش در خانه
              </label>

              <button className="button" disabled={saving}>{saving ? 'در حال ذخیره…' : 'ذخیره خودرو'}</button>
              <button className="button button-outline" type="button" onClick={() => {
                setEditing(null)
                setTab('vehicles')
              }}>انصراف</button>
            </form>
          </section>
        )}

        {tab === 'taxonomy' && (
          <section className="admin-card">
            <h2>برندها و دسته‌بندی‌ها</h2>
            <div className="admin-taxonomy">
              <div>
                <h3>برندها</h3>
                <form className="admin-actions" onSubmit={e => {
                  e.preventDefault()
                  addTaxonomy('brands')
                }}>
                  <input value={brandName} onChange={e => setBrandName(e.target.value)} placeholder="نام برند" required />
                  <button className="button">افزودن</button>
                </form>
                {brands.map(b => (
                  <p key={b.id}>
                    {b.name} · {vehicles.filter(v => v.brand_id === b.id).length} خودرو{' '}
                    <button className="text-link" onClick={() => removeTaxonomy('brands', b)}>حذف</button>
                  </p>
                ))}
              </div>

              <div>
                <h3>دسته‌بندی‌ها</h3>
                <form className="admin-actions" onSubmit={e => {
                  e.preventDefault()
                  addTaxonomy('categories')
                }}>
                  <input value={categoryName} onChange={e => setCategoryName(e.target.value)} placeholder="نام دسته" required />
                  <button className="button">افزودن</button>
                </form>
                {categories.map(c => (
                  <p key={c.id}>
                    {c.name} · {vehicles.filter(v => v.category_id === c.id).length} خودرو{' '}
                    <button className="text-link" onClick={() => removeTaxonomy('categories', c)}>حذف</button>
                  </p>
                ))}
              </div>
            </div>
          </section>
        )}

        {tab === 'inquiries' && (
          <section className="admin-card">
            <h2>درخواست‌ها</h2>
            <select value={inquiryFilter} onChange={e => setInquiryFilter(e.target.value)}>
              <option value="">همه وضعیت‌ها</option>
              <option value="pending">در انتظار</option>
              <option value="resolved">رسیدگی‌شده</option>
            </select>

            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>نام و تلفن</th><th>خودرو</th><th>تاریخ</th><th>پیام</th>
                    <th>وضعیت</th><th>یادداشت مدیر</th><th></th>
                  </tr>
                </thead>
                <tbody>
                  {visibleInquiries.map(i => (
                    <tr key={i.id}>
                      <td>{i.name}<br /><a href={`tel:${i.phone}`}>{i.phone}</a></td>
                      <td>{i.vehicle_name || '—'}</td>
                      <td>{i.created_at && Number.isFinite(Date.parse(i.created_at)) ? new Date(i.created_at).toLocaleDateString('fa-IR') : '—'}</td>
                      <td>{i.message}</td>
                      <td>
                        <select value={i.status} onChange={e => updateInquiry(i.id, { status: e.target.value })}>
                          <option value="pending">در انتظار</option>
                          <option value="resolved">رسیدگی‌شده</option>
                        </select>
                      </td>
                      <td>
                        <input
                          key={`${i.id}-${i.admin_note || ''}`}
                          defaultValue={i.admin_note || ''}
                          onBlur={e => {
                            if (e.target.value !== (i.admin_note || '')) {
                              void updateInquiry(i.id, { admin_note: e.target.value })
                            }
                          }}
                          placeholder="یادداشت داخلی"
                        />
                      </td>
                      <td>
                        <button className="text-link" type="button" onClick={() => removeInquiry(i.id)}>حذف درخواست</button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        )}

        {(tab === 'settings' || tab === 'content') && (
          <section className="admin-card">
            <h2>{tab === 'settings' ? 'تنظیمات سایت' : 'ویرایش متن‌های سایت'}</h2>

            {(tab === 'settings'
              ? ['identity', 'assets', 'homepage', 'contact', 'social', 'footer', 'floating']
              : ['content']
            ).map(key => (
              <div className="admin-setting" key={key}>
                <h3>
                  {{
                    identity: 'هویت سایت',
                    assets: 'تصاویر و نشان سایت',
                    homepage: 'بنر صفحه اصلی',
                    contact: 'اطلاعات تماس',
                    social: 'شبکه‌های اجتماعی',
                    footer: 'پاورقی',
                    floating: 'آیکون‌های شناور',
                    content: 'متن صفحات و برچسب‌ها'
                  }[key]}
                </h3>

                {key === 'assets' && (
                  <div className="admin-form">
                    {[
                      ['logo', 'لوگو'],
                      ['favicon', 'آیکن سایت (PNG/ICO)'],
                      ['banner', 'تصویر بنر اصلی'],
                      ['og_image', 'تصویر پیش‌نمایش شبکه‌های اجتماعی']
                    ].map(([field, label]) => (
                      <label key={field}>
                        {label}
                        <input
                          type="file"
                          accept={field === 'favicon' ? '.png,.ico,image/png,image/x-icon' : 'image/png,image/jpeg,image/webp'}
                          onChange={async e => {
                            const input = e.currentTarget
                            const file = input.files?.[0]
                            if (!file) return

                            const url = await upload(file)
                            if (url) {
                              setSettings((prev: Row) => ({
                                ...prev,
                                assets: { ...prev.assets, [field]: url }
                              }))
                            }
                            input.value = ''
                          }}
                        />
                        {settings.assets?.[field] && (
                          <span className="admin-image-preview">
                            <img src={settings.assets[field]} alt={`پیش‌نمایش ${label}`} width="150" loading="lazy" />
                            <button
                              type="button"
                              className="text-link"
                              onClick={() => setSettings({
                                ...settings,
                                assets: { ...settings.assets, [field]: '' }
                              })}
                            >
                              حذف
                            </button>
                          </span>
                        )}
                      </label>
                    ))}
                  </div>
                )}

                {(key === 'assets'
                  ? []
                  : (configFields[key] || Object.keys(settings.content || {}).map(k => [k, k]))
                ).map(([field, label]) => {
                  const isBooleanField = BOOLEAN_SETTING_FIELDS.has(field) || typeof settings[key]?.[field] === 'boolean'
                  const value = isBooleanField
                    ? (settings[key]?.[field] ?? true)
                    : (settings[key]?.[field] ?? '')

                  return (
                    <label className="admin-setting-field" key={field}>
                      {label}
                      {isBooleanField ? (
                        <input
                          type="checkbox"
                          checked={Boolean(value)}
                          onChange={e => setSettings({
                            ...settings,
                            [key]: { ...settings[key], [field]: e.target.checked }
                          })}
                        />
                      ) : (
                        <textarea
                          rows={field.includes('description') || key === 'content' ? 3 : 1}
                          value={value}
                          onChange={e => setSettings({
                            ...settings,
                            [key]: { ...settings[key], [field]: e.target.value }
                          })}
                        />
                      )}
                    </label>
                  )
                })}

                {key === 'content' && !Object.keys(settings.content || {}).length && (
                  <p>محتوای اولیه یافت نشد؛ ابتدا مهاجرت‌های Supabase را اجرا کنید.</p>
                )}

                <button className="button" onClick={() => saveSetting(key)} disabled={saving}>
                  {saving ? 'در حال ذخیره…' : 'ذخیره این بخش'}
                </button>
              </div>
            ))}
          </section>
        )}

        {tab === 'account' && (
          <section className="admin-card">
            <h2>تغییر رمز مدیر</h2>
            <form className="admin-form" onSubmit={saveAccount}>
              <label>
                رمز فعلی
                <input
                  type="password"
                  value={currentPassword}
                  onChange={e => setCurrentPassword(e.target.value)}
                  autoComplete="current-password"
                  required
                />
              </label>
              <label>
                رمز جدید (حداقل ۸ نویسه)
                <input
                  type="password"
                  minLength={8}
                  value={nextPassword}
                  onChange={e => setNextPassword(e.target.value)}
                  autoComplete="new-password"
                  required
                />
              </label>
              <button className="button">تغییر رمز عبور</button>
            </form>
            <p>حساب مدیر: {session.email} · ایجاد حساب عمومی غیرفعال است.</p>
          </section>
        )}
      </div>
    </main>
  )
}
