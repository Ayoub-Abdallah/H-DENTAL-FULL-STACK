import { useRef } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, ArrowRight, BadgeCheck, CircleDollarSign, Headset, ShieldCheck, Truck } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api } from '@/lib/api';
import type { Brand, Category, ProductList } from '@/lib/types';
import { useAuth } from '@/store/auth';
import { BrandWordmark } from '@/components/BrandWordmark';
import { CategoryCard } from '@/components/CategoryCard';
import { ProductCard, ProductCardSkeleton } from '@/components/ProductCard';
import { Arrow, SectionHeading, useTitle } from '@/components/ui';

/* ------------------------------------------------------------------ icons */

function ToothIcon({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 32 36" className={className} aria-hidden="true">
      <defs>
        <linearGradient id="tooth-g" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#18B8E8" />
          <stop offset="1" stopColor="#1880C0" />
        </linearGradient>
      </defs>
      <path
        d="M16 4.6C14 2.9 11.6 2 9.2 2 4.8 2 2 5.3 2 9.9c0 3.4 1.2 5.9 2.4 8.3.9 1.9 1.3 4 1.6 6.1l.6 5.2c.2 1.9 1.1 3.5 2.6 3.5 1.6 0 2.3-1.4 2.7-3.3l.9-4.4c.3-1.3.9-2.1 2-2.1h2.4c1.1 0 1.7.8 2 2.1l.9 4.4c.4 1.9 1.1 3.3 2.7 3.3 1.5 0 2.4-1.6 2.6-3.5l.6-5.2c.3-2.1.7-4.2 1.6-6.1 1.2-2.4 2.4-4.9 2.4-8.3C30 5.3 27.2 2 22.8 2c-2.4 0-4.8.9-6.8 2.6Z"
        fill="url(#tooth-g)"
      />
      <path d="M7 8.6c.5-2 2-3.2 4-3.4" stroke="#fff" strokeOpacity=".7" strokeWidth="1.6" fill="none" strokeLinecap="round" />
    </svg>
  );
}

function IconBubble({ children, size = 'md' }: { children: React.ReactNode; size?: 'md' | 'lg' }) {
  return (
    <span
      className={
        size === 'lg'
          ? 'flex size-[58px] shrink-0 items-center justify-center rounded-full bg-white text-primary-600 shadow-[0_10px_24px_-10px_rgba(15,150,199,0.35)]'
          : 'flex size-[50px] shrink-0 items-center justify-center rounded-full bg-white text-primary-600 shadow-[0_10px_24px_-12px_rgba(15,150,199,0.4)]'
      }
    >
      {children}
    </span>
  );
}

/* ------------------------------------------------------------------- hero */

function Hero() {
  const { t } = useI18n();
  const trust = [
    { icon: <ShieldCheck className="size-[22px]" strokeWidth={1.9} />, title: t('trust.certifiedTitle'), text: t('trust.certifiedText') },
    { icon: <Truck className="size-[22px]" strokeWidth={1.9} />, title: t('trust.deliveryTitle'), text: t('trust.deliveryText') },
    { icon: <Headset className="size-[22px]" strokeWidth={1.9} />, title: t('trust.supportTitle'), text: t('trust.supportText') },
    { icon: <CircleDollarSign className="size-[22px]" strokeWidth={1.9} />, title: t('trust.priceTitle'), text: t('trust.priceText') },
  ];
  return (
    <section className="relative -mt-[96px] overflow-hidden pt-[96px]">
      {/* backdrop washes */}
      <div className="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(900px_520px_at_0%_45%,#dbe9fd_0%,transparent_65%),radial-gradient(700px_460px_at_45%_-10%,#e9f2fe_0%,transparent_70%),linear-gradient(180deg,#eef5fe_0%,#f6f9ff_60%,#ffffff_100%)]" />
      <div className="pointer-events-none absolute -start-40 top-40 -z-10 size-[420px] rounded-full bg-[#a7e4f8]/50 blur-3xl" />

      {/* Clinic image (right) */}
      <div className="pointer-events-none absolute top-[98px] end-0 hidden h-[612px] w-[min(56vw,790px)] lg:block xl:end-[max(12px,calc((100vw-1440px)/2+22px))]">
        <img
          src="/images/clinic-banner.webp"
          alt=""
          className="h-full w-full object-cover object-left-top rtl:-scale-x-100"
          style={{
            maskImage: 'linear-gradient(90deg, transparent 0%, rgba(0,0,0,.55) 14%, #000 26%, #000 100%), linear-gradient(0deg, transparent 0%, #000 8%)',
            maskComposite: 'intersect',
            WebkitMaskImage: 'linear-gradient(90deg, transparent 0%, rgba(0,0,0,.55) 14%, #000 26%, #000 100%)',
          }}
          fetchPriority="high"
        />
      </div>

      <div className="container-x relative">
        <div className="grid min-h-[606px] items-start lg:grid-cols-[minmax(0,600px)_1fr]">
          <div className="pt-6 pb-10 sm:pt-12 lg:pt-[78px] lg:pb-0">
            <span className="pill mb-[18px] !border-primary-100 !bg-white/60 !px-4 !text-[12.5px] backdrop-blur">{t('hero.pill')}</span>
            <h1 className="font-display text-[40px] leading-[1.06] font-bold tracking-[-0.022em] text-navy-950 sm:text-[48px] xl:text-[54px]">
              {t('hero.title1')} <br className="max-sm:hidden" />
              {t('hero.title2')} <br className="max-sm:hidden" />
              <span className="text-gradient">{t('hero.title3')}</span>
            </h1>
            <p className="mt-[26px] max-w-[452px] text-[15.5px] leading-[1.6] text-ink">{t('hero.text')}</p>
            <div className="mt-9 flex flex-wrap gap-5">
              <Link to="/produits" className="btn-primary !h-[50px] !px-9">
                {t('hero.ctaPrimary')}
                <Arrow />
              </Link>
              <Link to="/inscription" className="btn-outline !h-[50px] !px-9">
                {t('hero.ctaSecondary')}
              </Link>
            </div>
          </div>

          {/* mobile image */}
          <div className="relative -mx-4 mb-8 sm:-mx-6 lg:hidden">
            <img src="/images/clinic-banner.webp" alt="" className="w-full rounded-3xl object-cover" />
          </div>
        </div>

        {/* trust badges */}
        <div className="relative z-10 grid grid-cols-2 gap-x-4 gap-y-5 pb-10 sm:gap-x-6 md:flex md:flex-wrap md:gap-x-9 lg:-translate-y-[70px] lg:pb-0">
          {trust.map((item) => (
            <div key={item.title} className="flex items-center gap-3">
              <IconBubble>{item.icon}</IconBubble>
              <div className="min-w-0">
                <p className="font-display text-[12px] font-semibold leading-snug text-navy-900 sm:whitespace-nowrap">{item.title}</p>
                <p className="mt-0.5 text-[10.5px] leading-snug text-muted sm:whitespace-nowrap">{item.text}</p>
              </div>
            </div>
          ))}
        </div>

        {/* floating card over the image */}
        <Link
          to="/produits"
          className="group absolute end-6 bottom-[2px] hidden w-[352px] items-center gap-4 rounded-[18px] border border-white bg-white/95 px-5 py-[18px] shadow-[0_24px_48px_-20px_rgba(16,56,140,0.45)] backdrop-blur transition hover:-translate-y-1 lg:flex xl:-end-[max(0px,calc((100vw-1440px)/2-8px))] 2xl:end-[-34px]"
          style={{ bottom: 44 }}
        >
          <ToothIcon className="h-[34px] w-auto shrink-0" />
          <span className="min-w-0 flex-1">
            <span className="block font-display text-[14.5px] font-semibold whitespace-nowrap text-navy-900">{t('hero.cardTitle')}</span>
            <span className="mt-1 block text-[12px] text-muted">{t('hero.cardText')}</span>
          </span>
          <Arrow className="text-primary-600 transition group-hover:translate-x-1" />
        </Link>
      </div>
    </section>
  );
}

/* ------------------------------------------------------------- categories */

function Categories() {
  const { t } = useI18n();
  const { data } = useQuery({ queryKey: ['categories'], queryFn: () => api<Category[]>('/categories') });
  return (
    <section className="container-x pt-2 pb-4 lg:-mt-[52px]">
      <SectionHeading pill={t('home.categoriesPill')} title={t('home.categoriesTitle')} link={{ to: '/categories', label: t('home.categoriesLink') }} />
      <div className="mt-7 grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-7 lg:gap-[22px]">
        {(data ?? Array.from({ length: 7 }, () => null)).map((c, i) =>
          c ? <CategoryCard key={c.id} category={c} /> : <div key={i} className="card aspect-[4/5] animate-pulse bg-sky-soft" />,
        )}
      </div>
    </section>
  );
}

/* ---------------------------------------------------------------- popular */

function Popular() {
  const { t, dir } = useI18n();
  const track = useRef<HTMLDivElement>(null);
  const { data, isLoading } = useQuery({
    queryKey: ['products', 'featured'],
    queryFn: () => api<ProductList>('/products?featured=1&limit=12'),
  });
  const items = data?.items.length ? data.items : [];

  const scroll = (direction: 1 | -1) => {
    const el = track.current;
    if (!el) return;
    const card = el.querySelector<HTMLElement>('[data-card]');
    const step = (card?.offsetWidth ?? 260) + 20;
    el.scrollBy({ left: direction * step * (dir === 'rtl' ? -1 : 1), behavior: 'smooth' });
  };

  const arrowBtn =
    'absolute top-[42%] z-10 hidden size-[46px] -translate-y-1/2 items-center justify-center rounded-full bg-white text-primary-600 shadow-[0_10px_26px_-10px_rgba(16,56,140,0.45)] transition hover:scale-105 hover:text-primary-700 md:flex';

  return (
    <section className="container-x pt-8 pb-4">
      <SectionHeading
        pill={t('home.popularPill')}
        title={t('home.popularTitle')}
        subtitle={t('home.popularSubtitle')}
        link={{ to: '/produits', label: t('home.popularLink') }}
      />
      <div className="relative mt-5">
        <button type="button" onClick={() => scroll(-1)} className={`${arrowBtn} -start-[23px] xl:-start-[48px]`} aria-label={t('home.previous')}>
          <ArrowLeft className="size-[19px] rtl:rotate-180" strokeWidth={2.2} />
        </button>
        <div ref={track} className="scrollbar-none -mx-2 flex snap-x snap-mandatory gap-5 overflow-x-auto scroll-smooth px-2 pt-1 pb-5">
          {isLoading
            ? Array.from({ length: 5 }, (_, i) => (
                <div key={i} className="w-[78%] shrink-0 sm:w-[44%] md:w-[31%] lg:w-[calc((100%-80px)/5)]">
                  <ProductCardSkeleton />
                </div>
              ))
            : items.map((p) => (
                <div key={p.id} data-card className="w-[78%] shrink-0 snap-start sm:w-[44%] md:w-[31%] lg:w-[calc((100%-80px)/5)]">
                  <ProductCard product={p} />
                </div>
              ))}
        </div>
        <button type="button" onClick={() => scroll(1)} className={`${arrowBtn} -end-[23px] xl:-end-[48px]`} aria-label={t('home.next')}>
          <ArrowRight className="size-[19px] rtl:rotate-180" strokeWidth={2.2} />
        </button>
      </div>
    </section>
  );
}

/* ----------------------------------------------------------------- brands */

function Brands() {
  const { t } = useI18n();
  const { data } = useQuery({ queryKey: ['brands'], queryFn: () => api<Brand[]>('/brands') });
  const shown = (data ?? []).slice(0, 6);
  return (
    <section className="pt-3 pb-3">
      <div className="relative mx-auto max-w-[1440px] overflow-hidden rounded-s-[40px] bg-gradient-to-r from-[#d2f1fc] via-[#f0fafd] to-[#eaf9fe] ms-[max(16px,calc((100vw-1440px)/2+40px))] lg:rounded-[40px] lg:rounded-e-none">
        <div className="pointer-events-none absolute inset-0 bg-[radial-gradient(520px_160px_at_55%_50%,rgba(255,255,255,0.95),transparent_70%)]" />
        <img
          src="/images/brands-tooth.webp"
          alt=""
          className="pointer-events-none absolute end-0 top-0 hidden h-full w-auto object-cover lg:block rtl:-scale-x-100"
          style={{ WebkitMaskImage: 'linear-gradient(90deg, transparent 0%, #000 35%)', maskImage: 'linear-gradient(90deg, transparent 0%, #000 35%)' }}
        />
        <div className="relative grid items-center gap-8 px-6 py-10 sm:px-10 lg:grid-cols-[minmax(0,390px)_1fr] lg:py-[30px] lg:ps-[42px] lg:pe-[230px]">
          <div>
            <h2 className="text-[21px] leading-[1.28] font-bold tracking-[-0.01em]">
              {t('home.brandsTitle1')}
              <br />
              {t('home.brandsTitle2')}
            </h2>
            <p className="mt-2.5 max-w-[370px] text-[12.5px] leading-[1.65] text-ink">{t('home.brandsText')}</p>
            <Link to="/marques" className="btn-outline mt-5 !h-[40px] !px-6 !text-[12.5px]">
              {t('home.brandsCta')}
              <Arrow />
            </Link>
          </div>
          <div className="flex flex-wrap items-center justify-center gap-x-12 gap-y-6 lg:justify-between lg:gap-x-8">
            {shown.map((b) => (
              <Link key={b.id} to={`/produits?brand=${b.slug}`} className="opacity-90 transition hover:scale-105 hover:opacity-100" title={b.name}>
                <BrandWordmark slug={b.slug} name={b.name} />
              </Link>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}

/* -------------------------------------------------------------------- cta */

function CtaBand() {
  const { t } = useI18n();
  const { user } = useAuth();
  const features = [
    { icon: <Truck className="size-[20px]" strokeWidth={1.9} />, title: t('home.ctaDeliveryTitle'), text: t('home.ctaDeliveryText') },
    { icon: <BadgeCheck className="size-[20px]" strokeWidth={1.9} />, title: t('home.ctaPaymentTitle'), text: t('home.ctaPaymentText') },
    { icon: <Headset className="size-[20px]" strokeWidth={1.9} />, title: t('home.ctaSupportTitle'), text: t('home.ctaSupportText') },
  ];
  return (
    <section className="px-0 pt-4 pb-2 sm:px-2">
      <div className="relative mx-auto max-w-[1440px] overflow-hidden rounded-[44px] bg-gradient-to-r from-[#d2f1fc] to-[#f0fafd]">
        {/* curved navy-to-cyan panel */}
        <div className="absolute inset-0 bg-gradient-to-br from-[#0d1442] via-[#1880c0] to-[#18b8e8] lg:hidden" />
        <svg className="absolute inset-y-0 start-0 hidden h-full w-[68%] rtl:-scale-x-100 lg:block" viewBox="0 0 980 240" preserveAspectRatio="none" aria-hidden="true">
          <defs>
            <linearGradient id="cta-g" x1="0" y1="0" x2="1" y2="0.3">
              <stop offset="0" stopColor="#0d1442" />
              <stop offset="0.55" stopColor="#1880c0" />
              <stop offset="1" stopColor="#18b8e8" />
            </linearGradient>
            <linearGradient id="cta-g2" x1="0" y1="0" x2="1" y2="0">
              <stop offset="0" stopColor="#ffffff" stopOpacity="0" />
              <stop offset="1" stopColor="#ffffff" stopOpacity="0.35" />
            </linearGradient>
          </defs>
          <path d="M0 0H735C650 60 610 150 520 240H0Z" fill="url(#cta-g)" />
          <path d="M735 0C650 60 610 150 520 240H560C640 150 690 60 780 0Z" fill="url(#cta-g2)" opacity=".7" />
        </svg>
        <img
          src="/images/cta-tooth.webp"
          alt=""
          className="pointer-events-none absolute end-0 top-0 hidden h-full w-auto object-cover lg:block rtl:-scale-x-100"
          style={{ WebkitMaskImage: 'linear-gradient(90deg, transparent 0%, #000 40%)', maskImage: 'linear-gradient(90deg, transparent 0%, #000 40%)' }}
        />
        <div className="relative grid gap-10 px-7 py-11 sm:px-12 lg:grid-cols-[minmax(0,560px)_1fr] lg:items-center lg:py-[30px] lg:ps-[98px] lg:pe-[230px]">
          <div className="max-lg:rounded-3xl">
            <span className="inline-flex rounded-full bg-[#0f96c7]/80 px-3.5 py-1 font-display text-[12px] font-semibold text-white ring-1 ring-white/15">{t('home.ctaPill')}</span>
            <h2 className="mt-2.5 text-[24px] leading-[1.15] font-bold tracking-[-0.01em] !text-white sm:text-[26px]">
              {t('home.ctaTitle1')}
              <br />
              {t('home.ctaTitle2')}
            </h2>
            <p className="mt-2 max-w-[460px] text-[12.5px] leading-[1.55] text-white/90">{t('home.ctaText')}</p>
            <div className="mt-5 flex flex-wrap items-center gap-6">
              {user ? (
                <Link to="/produits" className="inline-flex h-[46px] items-center gap-2 rounded-full bg-white px-8 font-display text-[13.5px] font-semibold text-primary-700 shadow-lg transition hover:bg-primary-50">
                  {t('hero.ctaPrimary')}
                  <Arrow />
                </Link>
              ) : (
                <>
                  <Link to="/inscription" className="inline-flex h-[42px] items-center rounded-full bg-white px-8 font-display text-[13.5px] font-semibold text-primary-700 shadow-lg transition hover:bg-primary-50">
                    {t('home.ctaRegister')}
                  </Link>
                  <Link to="/connexion" className="inline-flex items-center gap-2.5 font-display text-[13.5px] font-semibold text-white transition hover:gap-3.5">
                    {t('home.ctaLogin')}
                    <Arrow />
                  </Link>
                </>
              )}
            </div>
          </div>
          <div className="grid grid-cols-1 gap-6 sm:grid-cols-3 lg:gap-4">
            {features.map((f) => (
              <div key={f.title} className="flex items-center gap-3 sm:flex-col sm:items-start">
                <IconBubble>{f.icon}</IconBubble>
                <div>
                  <p className="font-display text-[13.5px] font-semibold text-white lg:text-navy-900">{f.title}</p>
                  <p className="mt-0.5 text-[12.5px] text-white/75 lg:text-muted">{f.text}</p>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}

export default function Home() {
  useTitle();
  return (
    <>
      <Hero />
      <Categories />
      <Popular />
      <Brands />
      <CtaBand />
    </>
  );
}
