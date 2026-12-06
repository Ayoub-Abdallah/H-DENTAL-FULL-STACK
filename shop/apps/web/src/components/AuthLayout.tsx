import { Suspense } from 'react';
import { Link, Outlet } from 'react-router-dom';
import { ArrowLeft, Award, CheckCircle2, Headphones, ShieldCheck, Truck } from 'lucide-react';
import { useI18n } from '@/i18n';
import { Logo } from './Logo';
import { MobileLangs } from './Header';
import { PageLoader } from './ui';

/** Brand side of the sign-in screens (large screens only). */
function BrandPanel() {
  const { t } = useI18n();
  const trust = [
    { icon: Award, label: t('trust.certifiedTitle') },
    { icon: Truck, label: t('trust.deliveryTitle') },
    { icon: Headphones, label: t('trust.supportTitle') },
  ];
  return (
    <aside className="relative isolate hidden overflow-hidden bg-[linear-gradient(155deg,#0d1442_0%,#1b266e_52%,#1880c0_100%)] text-white lg:block">
      <div aria-hidden="true" className="absolute inset-0 -z-10 opacity-[0.14] [background-image:radial-gradient(rgba(255,255,255,.9)_1px,transparent_1px)] [background-size:24px_24px] [mask-image:linear-gradient(180deg,black,transparent_75%)]" />
      <div aria-hidden="true" className="absolute -end-40 -top-48 -z-10 size-[560px] rounded-full bg-[#18b8e8] opacity-35 blur-3xl" />
      <div aria-hidden="true" className="absolute -bottom-40 -start-32 -z-10 size-[420px] rounded-full border-[60px] border-white/[0.05]" />
      {/* Teeth illustration blended into the gradient: glow behind, screen blend, faded towards the text. */}
      <div aria-hidden="true" className="pointer-events-none absolute -end-[16%] -bottom-[8%] -z-10 aspect-[1206/1305] w-[min(660px,50vw)]">
        <div className="absolute inset-[20%] rounded-full bg-[#4cc9ff] opacity-25 blur-[90px]" />
        <img
          src="/images/auth-teeth.webp"
          alt=""
          className="relative size-full object-contain opacity-70 mix-blend-screen saturate-[1.15] [mask-image:linear-gradient(110deg,transparent_6%,rgba(0,0,0,.55)_38%,black_68%)]"
        />
      </div>
      <div className="sticky top-0 flex h-dvh flex-col px-12 py-10 xl:px-16 xl:py-12">
        <Link to="/" className="flex w-fit items-center gap-3" aria-label="H Dental Products">
          <img src="/images/h-dental-logo-white.png" alt="" aria-hidden="true" className="h-10 w-10 object-contain drop-shadow-[0_4px_14px_rgba(0,0,0,0.3)]" />
          <span dir="ltr" className="flex flex-col font-display text-[13px] leading-[1.25] font-extrabold tracking-[0.2em]">
            <span>H DENTAL</span>
            <span className="text-[#8fe6ff]">PRODUCTS</span>
          </span>
        </Link>

        <div className="my-auto max-w-[460px] py-10">
          <span className="inline-flex items-center gap-2 rounded-full bg-white/12 px-3.5 py-1.5 text-[12px] font-semibold tracking-wide text-white/90 ring-1 ring-white/20 backdrop-blur">
            <ShieldCheck className="size-3.5" /> {t('auth.panelKicker')}
          </span>
          <h2 className="mt-6 text-[34px] leading-[1.15] font-bold tracking-[-0.015em] !text-white xl:text-[40px]">
            {t('home.ctaTitle1')} {t('home.ctaTitle2')}
          </h2>
          <p className="mt-4 text-[16px] leading-relaxed text-white/80">{t('home.ctaText')}</p>
          <ul className="mt-9 space-y-4 text-[15px]">
            {[t('auth.perks1'), t('auth.perks2'), t('auth.perks3')].map((p) => (
              <li key={p} className="flex items-center gap-3">
                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-white/15 ring-1 ring-white/25">
                  <CheckCircle2 className="size-4 text-[#a7e4f8]" />
                </span>
                {p}
              </li>
            ))}
          </ul>
        </div>

        <div className="grid grid-cols-3 gap-4 border-t border-white/15 pt-6">
          {trust.map(({ icon: Icon, label }) => (
            <div key={label} className="flex items-center gap-2.5 text-[13px] leading-tight font-medium text-white/85">
              <Icon className="size-5 shrink-0 text-[#6fd0f1]" />
              {label}
            </div>
          ))}
        </div>
      </div>
    </aside>
  );
}

/**
 * Full-screen layout for login, sign-up and password reset: no shop navigation, so the person can focus on one task.
 * The way back to the shop stays one click away in the top bar.
 */
export function AuthLayout() {
  const { t } = useI18n();
  return (
    <div className="grid min-h-dvh bg-white lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] xl:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
      <BrandPanel />
      <div className="flex min-h-dvh flex-col bg-[radial-gradient(120%_60%_at_50%_0%,#eef5ff_0%,#ffffff_60%)] lg:bg-none">
        <header className="flex items-center justify-between gap-4 px-5 pt-5 sm:px-8 sm:pt-6 lg:px-12">
          <Logo className="lg:hidden" />
          <Link to="/" className="hidden items-center gap-2 text-sm font-semibold text-muted transition hover:text-navy-900 lg:inline-flex">
            <ArrowLeft className="size-4 rtl:rotate-180" /> {t('auth.backToShop')}
          </Link>
          <MobileLangs />
        </header>
        <main className="flex flex-1 items-center justify-center px-5 py-10 sm:px-8 lg:px-12">
          <div className="w-full max-w-[420px]">
            <Suspense fallback={<PageLoader />}>
              <Outlet />
            </Suspense>
          </div>
        </main>
        <footer className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 px-5 pb-6 text-[13px] text-subtle">
          <Link to="/" className="transition hover:text-navy-800 lg:hidden">
            {t('auth.backToShop')}
          </Link>
          <Link to="/contact" className="transition hover:text-navy-800">
            {t('nav.contact')}
          </Link>
          <Link to="/suivi" className="transition hover:text-navy-800">
            {t('nav.trackOrder')}
          </Link>
          <span>© {new Date().getFullYear()} H Dental Products</span>
        </footer>
      </div>
    </div>
  );
}
