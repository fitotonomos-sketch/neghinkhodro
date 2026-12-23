import { useCallback, useEffect, useMemo, useState } from 'react'
import { apiRequest, getCsrfToken, setCsrfToken } from '../lib/api'

type Row = Record<string, any>

type AdminUser = {
  id: number
  email: string
  name: string
  role: 'super_admin' | 'admin' | 'editor'
}

const roleLabels: Record<string, string> = {
  super_admin: 'مدیر ارشد',
  admin: 'مدیر',
  editor: 'ویرایشگر'
}

const vehicleDefaults: Row = {
  name: '', model: '', trim: '', year: '', price: '', price_visible: true,
  engine_cc: '', power_hp: '', fuel_type: '', transmission: '', drivetrain: '',
  mileage: '', exterior_color: '', interior_color: '', condition: 'used',
  status: 'available', description: '', brand_id: '', category_id: '',
  featured: false, show_on_home: false, sort_order: 0, seo_title: '',
  meta_description: '', image_alt: '', main_image: '', technical_specs: [], gallery_json: []
}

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

const slug = (s: string) =>
  `${s.trim().toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-')}-${crypto.randomUUID().slice(0, 6)}`

function errorText(error: unknown): string {
  return error instanceof Error ? error.message : String(error)
}

export default function AdminPanel() {
  const [session, setSession] = useState<AdminUser | null>(null)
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
  const [storageCount, setStorageCount] = useState(0)

  const [admins, setAdmins] = useState<Row[]>([])
  const [newAdmin, setNewAdmin] = useState({ name: '', email: '', password: '', role: 'admin' })
  const [newAdminPassword, setNewAdminPassword] = useState<Record<number, string>>({})
  const [backups, setBackups] = useState<Row[]>([])
  const [backupBusy, setBackupBusy] = useState(false)

  const loadAdmins = useCallback(async () => {
    try {
      const data = await apiRequest<{ admins: Row[] }>('/admin/admins')
      setAdmins(data.admins || [])
    } catch (error) {
      setNotice(errorText(error))
    }
  }, [])

  const loadBackups = useCallback(async () => {
    try {
      const data = await apiRequest<{ backups: Row[] }>('/admin/backups')
      setBackups(data.backups || [])
    } catch (error) {
      setNotice(errorText(error))
    }
  }, [])

  const load = useCallback(async () => {
    try {
      const data = await apiRequest<Row>('/admin/bootstrap')
      setCsrfToken(data.admin?.csrf_token)
      setVehicles(data.vehicles || [])
      setInquiries(data.inquiries || [])
      setBrands(data.brands || [])
      setCategories(data.categories || [])
      setSettings(data.settings || {})
      setStorageCount(Number(data.storage?.bytes || 0))
      setSession(data.admin)

      if (data.admin?.role === 'super_admin') {
        await loadAdmins()
      } else {
        setAdmins([])
      }
      if (data.admin?.role === 'super_admin' || data.admin?.role === 'admin') {
        await loadBackups()
      } else {
        setBackups([])
      }
    } catch (error: any) {
      if (error?.status === 401) {
        setSession(null)
        return
      }
      setNotice(`بارگذاری پنل مدیریت ناموفق بود: ${errorText(error)}`)
    }
  }, [loadAdmins, loadBackups])

  useEffect(() => {
    let mounted = true

    getCsrfToken()
      .then(() => apiRequest<Row>('/admin/auth/session'))
      .then((data) => {
        if (!mounted) return
        setCsrfToken(data.csrf_token)
        if (data.authenticated) void load()
      })
      .catch((error) => {
        if (mounted) setNotice(`بازیابی نشست ناموفق بود: ${errorText(error)}`)
      })

    return () => {
      mounted = false
    }
  }, [load])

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
    try {
      await getCsrfToken()
      const data = await apiRequest<Row>('/admin/auth/login', {
        method: 'POST',
        body: { email: loginEmail.trim().toLowerCase(), password: loginPassword }
      })
      setCsrfToken(data.admin?.csrf_token)
      setLoginPassword('')
      setNotice('')
      await load()
    } catch (error) {
      setNotice(`ورود انجام نشد: ${errorText(error)}`)
    }
  }

  async function logout() {
    try {
      await apiRequest('/admin/auth/logout', { method: 'POST' })
    } catch {
      // Ignore network errors on logout; the local session is cleared either way.
    }
    setSession(null)
    setTab('dashboard')
    setNotice('')
    setCsrfToken(null)
    getCsrfToken(true).catch(() => {})
  }

  function editVehicle(v: Row) {
    setDraft({
      ...vehicleDefaults,
      ...v,
      year: v.year ?? '',
      price: v.price ?? '',
      technical_specs: v.technical_specs || [],
      gallery_json: v.gallery_json || []
    })
    setEditing(v.id)
    setTab('vehicle-form')
  }

  async function upload(file: File): Promise<string | null> {
    const allowed = /^image\/(jpeg|png|webp|x-icon|vnd\.microsoft\.icon)$/

    if (!allowed.test(file.type) || file.size > 5 * 1024 * 1024) {
      setNotice('فقط تصویر JPG، PNG، WebP یا آیکن تا ۵ مگابایت مجاز است.')
      return null
    }

    try {
      let optimized: Blob = file
      let ext =
        file.type === 'image/x-icon' || file.type === 'image/vnd.microsoft.icon'
          ? 'ico'
          : (file.name.split('.').pop()?.toLowerCase() || 'jpg')

      if (file.type !== 'image/x-icon' && file.type !== 'image/vnd.microsoft.icon') {
        try {
          const bitmap = await createImageBitmap(file)
          const scale = Math.min(1, 1600 / bitmap.width, 1200 / bitmap.height)
          const canvas = document.createElement('canvas')

          canvas.width = Math.max(1, Math.round(bitmap.width * scale))
          canvas.height = Math.max(1, Math.round(bitmap.height * scale))

          const ctx = canvas.getContext('2d')

          if (ctx) {
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
            optimized = await new Promise<Blob>((resolve, reject) =>
              canvas.toBlob(
                blob => blob ? resolve(blob) : reject(new Error('تصویر بهینه نشد.')),
                'image/webp',
                0.82
              )
            )
            ext = 'webp'
          }

          bitmap.close()
        } catch (error) {
          console.warn('[Negin Khodro] Image optimization skipped:', error)
          optimized = file
        }
      }

      const formData = new FormData()
      formData.append('file', optimized, `upload.${ext}`)
      const data = await apiRequest<{ url: string }>('/admin/uploads', { method: 'POST', formData })
      if (!data.url) throw new Error('نشانی تصویر دریافت نشد.')
      return data.url
    } catch (error) {
      setNotice(`بارگذاری تصویر ناموفق بود: ${errorText(error)}`)
      return null
    }
  }

  async function saveVehicle(e: React.FormEvent) {
    e.preventDefault()

    if (!String(draft.name || '').trim()) {
      setNotice('نام خودرو را وارد کنید.')
      return
    }

    setSaving(true)

    try {
      const payload: Row = {
        ...draft,
        name: String(draft.name).trim(),
        year: draft.year ? Number(draft.year) : null,
        price: draft.price ? Number(draft.price) : null,
        engine_cc: draft.engine_cc ? Number(draft.engine_cc) : null,
        power_hp: draft.power_hp ? Number(draft.power_hp) : null,
        mileage: draft.mileage ? Number(draft.mileage) : null,
        sort_order: Number(draft.sort_order) || 0,
        brand_id: draft.brand_id || null,
        category_id: draft.category_id || null,
        technical_specs: draft.technical_specs || [],
        gallery_json: draft.gallery_json || []
      }

      if (!payload.slug) payload.slug = slug(payload.name)
      delete payload.id
      delete payload.created_at
      delete payload.updated_at

      if (editing) {
        await apiRequest(`/admin/vehicles/${editing}`, { method: 'PATCH', body: payload })
      } else {
        await apiRequest('/admin/vehicles', { method: 'POST', body: payload })
      }

      setNotice('خودرو با موفقیت ذخیره شد.')
      setDraft(vehicleDefaults)
      setEditing(null)
      await load()
      setTab('vehicles')
    } catch (error) {
      setNotice(`ذخیره خودرو ناموفق بود: ${errorText(error)}`)
    } finally {
      setSaving(false)
    }
  }

  async function removeVehicles(ids: string[]) {
    if (!ids.length || !confirm(`حذف ${ids.length} خودرو؟`)) return

    try {
      await apiRequest('/admin/vehicles/bulk-delete', { method: 'POST', body: { ids } })
      setNotice('حذف انجام شد.')
      setSelected([])
      await load()
    } catch (error) {
      setNotice(`حذف ناموفق بود: ${errorText(error)}`)
    }
  }

  async function saveSetting(key: string) {
    setSaving(true)
    try {
      await apiRequest(`/admin/settings/${key}`, {
        method: 'PUT',
        body: { value: settings[key] ?? {} }
      })
      setNotice('تنظیمات با موفقیت ذخیره شد.')
      await load()
    } catch (error) {
      setNotice(`ذخیره تنظیمات ناموفق بود: ${errorText(error)}`)
    } finally {
      setSaving(false)
    }
  }

  async function saveAccount(e: React.FormEvent) {
    e.preventDefault()

    if (!currentPassword) {
      setNotice('برای تغییر رمز، رمز فعلی را وارد کنید.')
      return
    }
    if (nextPassword.length < 8) {
      setNotice('رمز جدید باید حداقل ۸ نویسه باشد.')
      return
    }

    try {
      await apiRequest('/admin/account/password', {
        method: 'POST',
        body: { current_password: currentPassword, new_password: nextPassword }
      })
      setNotice('رمز تغییر کرد.')
      setCurrentPassword('')
      setNextPassword('')
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function addTaxonomy(kind: 'brands' | 'categories') {
    const name = kind === 'brands' ? brandName : categoryName
    if (!name.trim()) return

    try {
      await apiRequest(`/admin/${kind}`, { method: 'POST', body: { name: name.trim() } })
      setNotice('ثبت شد.')
      if (kind === 'brands') setBrandName('')
      else setCategoryName('')
      await load()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function removeTaxonomy(kind: 'brands' | 'categories', row: Row) {
    const field = kind === 'brands' ? 'brand_id' : 'category_id'

    if (vehicles.some(v => v[field] === row.id)) {
      setNotice('ابتدا خودروهای وابسته را به مورد دیگری منتقل کنید.')
      return
    }

    if (!confirm(`حذف «${row.name}»؟`)) return

    try {
      await apiRequest(`/admin/${kind}/${row.id}`, { method: 'DELETE' })
      setNotice('حذف شد.')
      await load()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function updateInquiry(id: string, patch: Row) {
    try {
      await apiRequest(`/admin/inquiries/${id}`, { method: 'PATCH', body: patch })
      setNotice('درخواست به‌روزرسانی شد.')
      await load()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function removeInquiry(id: string) {
    if (!confirm('این درخواست برای همیشه حذف شود؟')) return

    try {
      await apiRequest(`/admin/inquiries/${id}`, { method: 'DELETE' })
      setNotice('درخواست حذف شد.')
      await load()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function updateVehicle(id: string, patch: Row) {
    try {
      await apiRequest(`/admin/vehicles/${id}`, { method: 'PATCH', body: patch })
      setNotice('خودرو به‌روزرسانی شد.')
      await load()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function addAdmin(e: React.FormEvent) {
    e.preventDefault()
    try {
      await apiRequest('/admin/admins', { method: 'POST', body: newAdmin })
      setNotice('حساب مدیر ایجاد شد.')
      setNewAdmin({ name: '', email: '', password: '', role: 'admin' })
      await loadAdmins()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function updateAdmin(id: number, patch: Row) {
    try {
      await apiRequest(`/admin/admins/${id}`, { method: 'PATCH', body: patch })
      setNotice('حساب مدیر به‌روزرسانی شد.')
      if (id === session?.id) await load()
      else await loadAdmins()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function removeAdmin(id: number, email: string) {
    if (!confirm(`حساب مدیر «${email}» حذف شود؟`)) return
    try {
      await apiRequest(`/admin/admins/${id}`, { method: 'DELETE' })
      setNotice('حساب مدیر حذف شد.')
      await loadAdmins()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  async function createBackup() {
    setBackupBusy(true)
    try {
      await apiRequest('/admin/backups', { method: 'POST' })
      setNotice('بکاپ کامل پایگاه داده و فایل‌ها ساخته شد.')
      await loadBackups()
    } catch (error) {
      setNotice(`ایجاد بکاپ ناموفق بود: ${errorText(error)}`)
    } finally {
      setBackupBusy(false)
    }
  }

  async function removeBackup(name: string) {
    if (!confirm(`فایل بکاپ «${name}» حذف شود؟`)) return
    try {
      await apiRequest(`/admin/backups/${encodeURIComponent(name)}`, { method: 'DELETE' })
      setNotice('فایل بکاپ حذف شد.')
      await loadBackups()
    } catch (error) {
      setNotice(errorText(error))
    }
  }

  const uploadField = (key: string, label: string) => (
    <label className="wide">
      {label}
      <input
        type="file"
        accept="image/png,image/jpeg,image/webp"
        onChange={async e => {
          const file = e.target.files?.[0]
          if (!file) return

          const url = await upload(file)
          if (url) setDraft((d: Row) => ({ ...d, [key]: url }))
        }}
      />
      {draft[key] && <img src={draft[key]} alt="پیش‌نمایش" width="130" loading="lazy" />}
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
            <button className="button">ورود امن</button>
          </form>
          {notice && <p className="admin-notice" role="alert">{notice}</p>}
        </div>
      </main>
    )
  }

  const canEditSettings = session.role === 'super_admin' || session.role === 'admin'
  const canViewBackups = session.role === 'super_admin' || session.role === 'admin'
  const canManageAdmins = session.role === 'super_admin'
  const canDeleteInquiries = session.role === 'super_admin' || session.role === 'admin'

  const tabs: [string, string][] = [
    ['dashboard', 'داشبورد'],
    ['vehicles', 'خودروها'],
    ['vehicle-form', editing ? 'ویرایش خودرو' : 'افزودن خودرو'],
    ['taxonomy', 'برندها و دسته‌ها'],
    ['inquiries', 'درخواست‌ها'],
    ...(canEditSettings ? [['settings', 'تنظیمات سایت'], ['content', 'ویرایش محتوا']] as [string, string][] : []),
    ...(canViewBackups ? [['backups', 'پشتیبان‌گیری']] as [string, string][] : []),
    ...(canManageAdmins ? [['admins', 'مدیران']] as [string, string][] : []),
    ['account', 'حساب مدیر']
  ]

  return (
    <main className="admin-shell">
      <div className="admin-wrap">
        <header className="admin-top">
          <div>
            <p className="eyebrow">NEGIN KHODRO</p>
            <h1>مدیریت نمایشگاه</h1>
            <p>{session.email} · {roleLabels[session.role] || session.role}</p>
          </div>
          <div>
            <a className="button button-outline" href="/">نمایش سایت</a>{' '}
            <button className="button button-outline" onClick={logout}>خروج</button>
          </div>
        </header>

        <nav className="admin-tabs">
          {tabs.map(([k, n]) => (
            <button
              key={k}
              className={tab === k ? 'active' : ''}
              onClick={() => {
                setTab(k)
                if (k === 'vehicle-form' && !editing) setDraft(vehicleDefaults)
                if (k === 'admins') void loadAdmins()
                if (k === 'backups') void loadBackups()
              }}
            >
              {n}
            </button>
          ))}
        </nav>

        {notice && <p className="admin-notice" role="status">{notice}</p>}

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
                ['حجم فایل‌های ذخیره‌شده', `${(storageCount / 1024 / 1024).toFixed(1)} MB`]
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
                setTab('vehicle-form')
              }}>افزودن خودرو</button>
              <button className="button button-outline" onClick={() => setTab('taxonomy')}>افزودن برند</button>
              {canEditSettings && (
                <button className="button button-outline" onClick={() => setTab('settings')}>ویرایش صفحه اصلی</button>
              )}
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
                    <th><input type="checkbox" aria-label="انتخاب همه" onChange={e => setSelected(e.target.checked ? filtered.map(v => v.id) : [])} /></th>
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
                          type="number"
                          defaultValue={v.sort_order}
                          onBlur={e => {
                            const next = Number(e.target.value)
                            if (next !== Number(v.sort_order)) void updateVehicle(v.id, { sort_order: next })
                          }}
                        />
                      </td>
                      <td>
                        <button className="text-link" onClick={() => editVehicle(v)}>ویرایش</button> ·{' '}
                        <button className="text-link" onClick={() => {
                          const copy = { ...v, id: undefined, slug: slug(v.name) }
                          delete copy.id
                          setDraft({ ...vehicleDefaults, ...copy, name: `${v.name} (کپی)` })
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
                ['name', 'نام'], ['model', 'مدل'], ['trim', 'تیپ'], ['year', 'سال'],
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
                    const list = await Promise.all(Array.from(e.target.files || []).map(upload))
                    setDraft((d: Row) => ({
                      ...d,
                      gallery_json: [...(d.gallery_json || []), ...list.filter(Boolean)]
                    }))
                  }}
                />
                {(draft.gallery_json || []).map((url: string, i: number) => (
                  <span key={`${url}-${i}`}>
                    <img src={url} alt="" width="65" loading="lazy" />
                    <button type="button" onClick={() => setDraft({
                      ...draft,
                      gallery_json: draft.gallery_json.filter((_: string, n: number) => n !== i)
                    })}>حذف</button>
                  </span>
                ))}
              </label>

              <label className="wide">
                مشخصات فنی (هر سطر: نام | مقدار)
                <textarea
                  value={(draft.technical_specs || []).map((x: Row) => `${x.key} | ${x.value}`).join('\n')}
                  onChange={e => setDraft({
                    ...draft,
                    technical_specs: e.target.value.split('\n').filter(Boolean).map((line: string) => {
                      const [key, ...value] = line.split('|')
                      return { key: key?.trim(), value: value.join('|').trim() }
                    })
                  })}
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
                      <td>{new Date(i.created_at).toLocaleDateString('fa-IR')}</td>
                      <td>{i.message}</td>
                      <td>
                        <select value={i.status} onChange={e => updateInquiry(i.id, { status: e.target.value })}>
                          <option value="pending">در انتظار</option>
                          <option value="resolved">رسیدگی‌شده</option>
                        </select>
                      </td>
                      <td>
                        <input
                          defaultValue={i.admin_note || ''}
                          onBlur={e => {
                            if (e.target.value !== (i.admin_note || '')) void updateInquiry(i.id, { admin_note: e.target.value })
                          }}
                          placeholder="یادداشت داخلی"
                        />
                      </td>
                      <td>
                        {canDeleteInquiries && (
                          <button className="text-link" type="button" onClick={() => removeInquiry(i.id)}>حذف درخواست</button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        )}

        {(tab === 'settings' || tab === 'content') && canEditSettings && (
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
                            const file = e.target.files?.[0]
                            if (!file) return

                            const url = await upload(file)
                            if (url) {
                              setSettings({
                                ...settings,
                                assets: { ...settings.assets, [field]: url }
                              })
                            }
                          }}
                        />
                        {settings.assets?.[field] && (
                          <img src={settings.assets[field]} alt={`پیش‌نمایش ${label}`} width="150" loading="lazy" />
                        )}
                      </label>
                    ))}
                  </div>
                )}

                {(key === 'assets'
                  ? []
                  : (configFields[key] || Object.keys(settings.content || {}).map(k => [k, k]))
                ).map(([field, label]) => {
                  const value = settings[key]?.[field] ?? ''

                  return (
                    <label className="admin-setting-field" key={field}>
                      {label}
                      {typeof value === 'boolean' ? (
                        <input
                          type="checkbox"
                          checked={value}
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
                  <p>محتوای اولیه یافت نشد؛ فایل database.sql را بررسی کنید.</p>
                )}

                <button className="button" onClick={() => saveSetting(key)} disabled={saving}>
                  {saving ? 'در حال ذخیره…' : 'ذخیره این بخش'}
                </button>
              </div>
            ))}
          </section>
        )}

        {tab === 'backups' && canViewBackups && (
          <section className="admin-card">
            <h2>پشتیبان‌گیری پایگاه داده و فایل‌ها</h2>
            <p>
              هر بکاپ یک فایل ZIP شامل دامپ کامل دیتابیس (<code>database.sql</code>) و همه تصاویر پوشه
              <code> uploads</code> است. فایل‌ها در پوشه محافظت‌شده <code>_private/backups</code> ذخیره می‌شوند.
            </p>
            <div className="admin-actions">
              <button className="button" onClick={createBackup} disabled={backupBusy}>
                {backupBusy ? 'در حال ساخت بکاپ…' : 'ساخت بکاپ جدید'}
              </button>
              <button className="button button-outline" onClick={() => void loadBackups()}>بازخوانی فهرست</button>
            </div>
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr><th>نام فایل</th><th>تاریخ</th><th>حجم</th><th>عملیات</th></tr>
                </thead>
                <tbody>
                  {backups.length === 0 && (
                    <tr><td colSpan={4}>هنوز بکاپی ساخته نشده است.</td></tr>
                  )}
                  {backups.map(b => (
                    <tr key={b.name}>
                      <td dir="ltr">{b.name}</td>
                      <td>{new Date(b.created_at).toLocaleString('fa-IR')}</td>
                      <td>{(Number(b.size) / 1024 / 1024).toFixed(2)} MB</td>
                      <td>
                        <a className="text-link" href={`/api/admin/backups/${encodeURIComponent(b.name)}/download`}>دانلود</a> ·{' '}
                        <button className="text-link" onClick={() => removeBackup(b.name)}>حذف</button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        )}

        {tab === 'admins' && canManageAdmins && (
          <section className="admin-card">
            <h2>مدیران و سطح دسترسی</h2>
            <p>
              مدیر ارشد: دسترسی کامل شامل مدیریت مدیران. مدیر: خودروها، تنظیمات، درخواست‌ها و بکاپ.
              ویرایشگر: مدیریت خودروها، برندها و پیگیری درخواست‌ها.
            </p>
            <form className="admin-form" onSubmit={addAdmin}>
              <label>
                نام
                <input value={newAdmin.name} onChange={e => setNewAdmin({ ...newAdmin, name: e.target.value })} />
              </label>
              <label>
                ایمیل
                <input type="email" required value={newAdmin.email} onChange={e => setNewAdmin({ ...newAdmin, email: e.target.value })} />
              </label>
              <label>
                رمز عبور (حداقل ۸ نویسه)
                <input type="password" minLength={8} required value={newAdmin.password} onChange={e => setNewAdmin({ ...newAdmin, password: e.target.value })} autoComplete="new-password" />
              </label>
              <label>
                نقش
                <select value={newAdmin.role} onChange={e => setNewAdmin({ ...newAdmin, role: e.target.value })}>
                  {Object.entries(roleLabels).map(([v, n]) => <option key={v} value={v}>{n}</option>)}
                </select>
              </label>
              <button className="button">افزودن مدیر</button>
            </form>

            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr><th>ایمیل</th><th>نام</th><th>نقش</th><th>وضعیت</th><th>رمز جدید</th><th>عملیات</th></tr>
                </thead>
                <tbody>
                  {admins.map(a => (
                    <tr key={a.id}>
                      <td dir="ltr">{a.email}</td>
                      <td>{a.name || '—'}</td>
                      <td>
                        <select
                          value={a.role}
                          disabled={a.id === session.id}
                          onChange={e => updateAdmin(a.id, { role: e.target.value })}
                        >
                          {Object.entries(roleLabels).map(([v, n]) => <option key={v} value={v}>{n}</option>)}
                        </select>
                      </td>
                      <td>
                        <input
                          type="checkbox"
                          checked={!!a.is_active}
                          disabled={a.id === session.id}
                          onChange={e => updateAdmin(a.id, { is_active: e.target.checked })}
                        />
                      </td>
                      <td>
                        <div className="admin-actions">
                          <input
                            type="password"
                            minLength={8}
                            placeholder="حداقل ۸ نویسه"
                            value={newAdminPassword[a.id] || ''}
                            onChange={e => setNewAdminPassword({ ...newAdminPassword, [a.id]: e.target.value })}
                          />
                          <button
                            className="text-link"
                            type="button"
                            disabled={(newAdminPassword[a.id] || '').length < 8}
                            onClick={async () => {
                              await updateAdmin(a.id, { password: newAdminPassword[a.id] })
                              setNewAdminPassword({ ...newAdminPassword, [a.id]: '' })
                            }}
                          >تغییر رمز</button>
                        </div>
                      </td>
                      <td>
                        {a.id !== session.id && (
                          <button className="text-link" onClick={() => removeAdmin(a.id, a.email)}>حذف</button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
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
