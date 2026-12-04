import { useEffect, useRef, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import { ChevronDown, Heart, LayoutDashboard, LogOut, Menu, Package, ShoppingCart, User, X, Search } from 'lucide-react';
import { LANGS, useI18n, type Lang, type TKey } from '@/i18n';
import { cx } from '@/lib/format';
import { useAuth } from '@/store/auth';
import { useCart } from '@/store/cart';
import { Logo } from './Logo';
import { SearchBox } from './SearchBox';

export const NAV: { to: string; key: TKey; end?: boolean }[] = [
  { to: '/', key: 'nav.home', end: true },
  { to: '/produits', key: 'nav.products' },
  { to: '/categories', key: 'nav.categories' },
  { to: '/a-propos', key: 'nav.about' },
  { to: '/contact', key: 'nav.contact' },
];

function useClickOutside<T extends HTMLElement>(onOutside: () => void) {
  const ref = useRef<T>(null);
  useEffect(() => {
    const h = (e: MouseEvent) => ref.current && !ref.current.contains(e.target as Node) && onOutside();
    document.addEventListener('mousedown', h);
    return () => document.removeEventListener('mousedown', h);
  }, [onOutside]);
  return ref;
}

function LangSwitch() {
  const { lang, setLang } = useI18n();
  const [open, setOpen] = useState(false);
  const ref = useClickOutside<HTMLDivElement>(() => setOpen(false));
  const names: Record<Lang, string> = { fr: 'Français', ar: 'العربية', en: 'English' };
  return (
    <div ref={ref} className="relative">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        className="flex h-10 items-center gap-1.5 rounded-full px-2.5 font-display text-[13px] font-bold text-navy-900 transition hover:bg-white/70"
        aria-haspopup="listbox"
        aria-expanded={open}
      >
        {lang.toUpperCase()}
        <ChevronDown className={cx('size-3.5 transition', open && 'rotate-180')} strokeWidth={2.6} />
      </button>
      {open && (
        <ul role="listbox" className="absolute end-0 top-[calc(100%+6px)] z-50 w-40 overflow-hidden rounded-2xl border border-line bg-white py-1.5 shadow-[var(--shadow-card-hover)]">
          {LANGS.map((l) => (
            <li key={l}>
              <button
                type="button"
                role="option"
                aria-selected={l === lang}
                onClick={() => {
                  setLang(l);
                  setOpen(false);
                }}
                className={cx('flex w-full items-center justify-between px-4 py-2 text-start text-sm transition hover:bg-sky-soft', l === lang ? 'font-semibold text-primary-600' : 'text-navy-800')}
              >
                {names[l]}
                <span className="text-[11px] font-bold text-subtle">{l.toUpperCase()}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

const iconBtn =
  'relative flex size-[46px] items-center justify-center rounded-full bg-white/55 text-navy-900 shadow-[inset_0_0_0_1px_rgba(255,255,255,0.8)] backdrop-blur transition hover:bg-white hover:shadow-[var(--shadow-soft)]';

function AccountMenu() {
  const { t } = useI18n();
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const ref = useClickOutside<HTMLDivElement>(() => setOpen(false));
  if (!user) {
    return (
      <Link to="/connexion" className={iconBtn} aria-label={t('nav.login')} title={t('nav.login')}>
        <User className="size-[21px]" strokeWidth={2} />
      </Link>
    );
  }
  const item = 'flex w-full items-center gap-3 px-4 py-2.5 text-start text-sm text-navy-800 transition hover:bg-sky-soft';
  return (
    <div ref={ref} className="relative">
      <button type="button" onClick={() => setOpen((o) => !o)} className={iconBtn} aria-label={t('nav.account')} aria-expanded={open}>
        <User className="size-[21px]" strokeWidth={2} />
        <span className="absolute end-1 bottom-1 size-2.5 rounded-full border-2 border-white bg-emerald-400" />
      </button>
      {open && (
        <div className="absolute end-0 top-[calc(100%+8px)] z-50 w-60 overflow-hidden rounded-2xl border border-line bg-white py-1.5 shadow-[var(--shadow-card-hover)]" onClick={() => setOpen(false)}>
          <div className="border-b border-line px-4 py-3">
            <p className="truncate font-display text-sm font-bold text-navy-900">{user.fullName}</p>
            <p className="truncate text-xs text-muted">{user.email}</p>
          </div>
          {user.role === 'admin' && (
            <Link to="/admin" className={item}>
              <LayoutDashboard className="size-4 text-primary-500" /> {t('nav.admin')}
            </Link>
          )}
          <Link to="/compte" className={item}>
            <User className="size-4 text-primary-500" /> {t('nav.account')}
          </Link>
          <Link to="/compte/commandes" className={item}>
            <Package className="size-4 text-primary-500" /> {t('nav.orders')}
          </Link>
          <Link to="/compte/favoris" className={item}>
            <Heart className="size-4 text-primary-500" /> {t('nav.wishlist')}
          </Link>
          <button
            type="button"
            className={cx(item, 'border-t border-line text-red-500')}
            onClick={() => {
              logout();
              navigate('/');
            }}
          >
            <LogOut className="size-4" /> {t('nav.logout')}
          </button>
        </div>
      )}
    </div>
  );
}

export function Header() {
  const { t } = useI18n();
  const { count } = useCart();
  const location = useLocation();
  const [mobileOpen, setMobileOpen] = useState(false);
  const [mobileSearch, setMobileSearch] = useState(false);
  const [scrolled, setScrolled] = useState(false);

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  useEffect(() => {
    setMobileOpen(false);
    setMobileSearch(false);
  }, [location.pathname, location.search]);

  return (
    <header
      className={cx(
        'sticky top-0 z-40 transition-all duration-300',
        scrolled ? 'bg-white/80 shadow-[0_10px_30px_-20px_rgba(16,56,140,0.45)] backdrop-blur-xl' : 'bg-transparent',
      )}
    >
      <div className={cx('container-x flex items-center gap-4 transition-all duration-300', scrolled ? 'h-[76px]' : 'h-[96px]')}>
        <Logo className="shrink-0" />

        <nav className="ms-6 hidden items-center gap-1 lg:flex xl:ms-[90px] xl:gap-4" aria-label="Main">
          {NAV.map((n) => (
            <NavLink
              key={n.to}
              to={n.to}
              end={n.end}
              className={({ isActive }) =>
                cx(
                  'relative px-3 py-2 font-display text-[13.5px] font-medium transition-colors',
                  isActive ? 'text-primary-600' : 'text-navy-800 hover:text-primary-600',
                )
              }
            >
              {({ isActive }) => (
                <>
                  {t(n.key)}
                  <span
                    className={cx(
                      'absolute start-3 -bottom-1 h-[2.5px] w-[calc(100%-1.5rem)] origin-left -rotate-[4deg] rounded-full bg-gradient-to-r from-primary-400 to-primary-600 transition-transform duration-300',
                      isActive ? 'scale-x-100' : 'scale-x-0',
                    )}
                  />
                </>
              )}
            </NavLink>
          ))}
        </nav>

        <div className="ms-auto flex items-center gap-2 sm:gap-3">
          <SearchBox className="hidden w-[250px] xl:block 2xl:w-[262px]" />
          <button type="button" className={cx(iconBtn, 'xl:hidden')} onClick={() => setMobileSearch((s) => !s)} aria-label={t('nav.searchPlaceholder')}>
            <Search className="size-[20px]" strokeWidth={2} />
          </button>
          <div className="hidden sm:block xl:ms-4">
            <LangSwitch />
          </div>
          <div className="hidden sm:block">
            <AccountMenu />
          </div>
          <Link to="/panier" className={iconBtn} aria-label={t('nav.cart')}>
            <ShoppingCart className="size-[21px]" strokeWidth={2} />
            <span
              className={cx(
                'absolute -end-0.5 -top-0.5 flex h-[19px] min-w-[19px] items-center justify-center rounded-full bg-gradient-to-b from-[#2bbce8] to-[#0d7aa6] px-1 font-display text-[10.5px] font-bold text-white ring-2 ring-white transition',
                count === 0 && 'opacity-95',
              )}
            >
              {count > 99 ? '99+' : count}
            </span>
          </Link>
          <button type="button" className={cx(iconBtn, 'lg:hidden')} onClick={() => setMobileOpen(true)} aria-label={t('nav.menu')}>
            <Menu className="size-[21px]" />
          </button>
        </div>
      </div>

      {mobileSearch && (
        <div className="container-x pb-4 xl:hidden">
          <SearchBox onDone={() => setMobileSearch(false)} />
        </div>
      )}

      {mobileOpen && (
        <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true">
          <div className="absolute inset-0 bg-navy-950/40 backdrop-blur-sm" onClick={() => setMobileOpen(false)} />
          <div className="absolute inset-y-0 end-0 flex w-[86%] max-w-sm flex-col bg-white p-6 shadow-2xl">
            <div className="flex items-center justify-between">
              <Logo />
              <button type="button" onClick={() => setMobileOpen(false)} className="flex size-10 items-center justify-center rounded-full bg-sky-soft" aria-label={t('common.close')}>
                <X className="size-5" />
              </button>
            </div>
            <nav className="mt-8 flex flex-col gap-1">
              {NAV.map((n) => (
                <NavLink
                  key={n.to}
                  to={n.to}
                  end={n.end}
                  className={({ isActive }) => cx('rounded-xl px-4 py-3 font-display text-[16px] font-semibold', isActive ? 'bg-primary-50 text-primary-600' : 'text-navy-900')}
                >
                  {t(n.key)}
                </NavLink>
              ))}
              <NavLink to="/marques" className="rounded-xl px-4 py-3 font-display text-[16px] font-semibold text-navy-900">
                {t('nav.brands')}
              </NavLink>
              <NavLink to="/suivi" className="rounded-xl px-4 py-3 font-display text-[16px] font-semibold text-navy-900">
                {t('nav.trackOrder')}
              </NavLink>
            </nav>
            <MobileAccount />
            <div className="mt-auto flex items-center gap-2 pt-6">
              <MobileLangs />
            </div>
          </div>
        </div>
      )}
    </header>
  );
}

function MobileAccount() {
  const { t } = useI18n();
  const { user, logout } = useAuth();
  if (!user) {
    return (
      <div className="mt-6 grid grid-cols-2 gap-3">
        <Link to="/connexion" className="btn-outline !h-11 !px-4 !text-sm">
          {t('nav.login')}
        </Link>
        <Link to="/inscription" className="btn-primary !h-11 !px-4 !text-sm">
          {t('nav.register')}
        </Link>
      </div>
    );
  }
  return (
    <div className="mt-6 rounded-2xl bg-sky-soft p-4">
      <p className="font-display font-bold text-navy-900">{user.fullName}</p>
      <div className="mt-3 flex flex-wrap gap-2 text-sm">
        {user.role === 'admin' && (
          <Link to="/admin" className="pill">
            {t('nav.admin')}
          </Link>
        )}
        <Link to="/compte" className="pill">
          {t('nav.account')}
        </Link>
        <Link to="/compte/commandes" className="pill">
          {t('nav.orders')}
        </Link>
        <button type="button" onClick={logout} className="pill !border-red-100 !bg-red-50 !text-red-500">
          {t('nav.logout')}
        </button>
      </div>
    </div>
  );
}

export function MobileLangs({ className }: { className?: string }) {
  const { lang, setLang } = useI18n();
  return (
    <div className={cx('flex items-center gap-1.5', className)}>
      {LANGS.map((l) => (
        <button
          key={l}
          type="button"
          onClick={() => setLang(l)}
          className={cx(
            'flex size-9 items-center justify-center rounded-full font-display text-[12px] font-bold transition',
            l === lang ? 'bg-primary-50 text-primary-600 ring-1 ring-primary-100' : 'text-navy-800 hover:bg-sky-soft',
          )}
        >
          {l.toUpperCase()}
        </button>
      ))}
    </div>
  );
}
