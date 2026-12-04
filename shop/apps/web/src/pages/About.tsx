import { Link } from 'react-router-dom';
import { BadgeCheck, CircleDollarSign, Headset, Truck } from 'lucide-react';
import { useI18n } from '@/i18n';
import { Arrow, Breadcrumbs, useTitle } from '@/components/ui';

export default function About() {
  const { t } = useI18n();
  useTitle(t('nav.about'));
  const values = [
    { icon: BadgeCheck, title: t('about.v1t'), text: t('about.v1') },
    { icon: Truck, title: t('about.v2t'), text: t('about.v2') },
    { icon: Headset, title: t('about.v3t'), text: t('about.v3') },
    { icon: CircleDollarSign, title: t('about.v4t'), text: t('about.v4') },
  ];
  const stats = [
    ['1 500+', t('about.stats1')],
    ['800+', t('about.stats2')],
    ['58', t('about.stats3')],
    ['40+', t('about.stats4')],
  ];
  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('nav.about') }]} />
      <div className="grid items-center gap-10 lg:grid-cols-2">
        <div>
          <span className="pill mb-4">{t('hero.pill')}</span>
          <h1 className="text-[34px] leading-tight font-extrabold tracking-[-0.02em] sm:text-[44px]">{t('about.title')}</h1>
          <p className="mt-5 text-[16px] leading-8 text-ink">{t('about.lead')}</p>
          <Link to="/produits" className="btn-primary mt-8">
            {t('hero.ctaPrimary')}
            <Arrow />
          </Link>
        </div>
        <div className="relative">
          <img src="/images/clinic-banner.webp" alt="" className="w-full rounded-[32px] shadow-[var(--shadow-card-hover)]" />
        </div>
      </div>

      <div className="mt-16 grid grid-cols-2 gap-4 lg:grid-cols-4">
        {stats.map(([n, label]) => (
          <div key={label} className="card p-6 text-center">
            <p className="text-gradient font-display text-[38px] font-extrabold" dir="ltr">
              {n}
            </p>
            <p className="mt-1 text-sm font-medium text-muted">{label}</p>
          </div>
        ))}
      </div>

      <div className="mt-16 grid gap-10 lg:grid-cols-[1fr_1.4fr]">
        <div>
          <h2 className="text-[28px] font-extrabold">{t('about.missionTitle')}</h2>
          <p className="mt-4 text-[15.5px] leading-8 text-ink">{t('about.mission')}</p>
        </div>
        <div>
          <h2 className="mb-5 text-[28px] font-extrabold">{t('about.valuesTitle')}</h2>
          <div className="grid gap-4 sm:grid-cols-2">
            {values.map(({ icon: Icon, title, text }) => (
              <div key={title} className="card p-5">
                <span className="flex size-12 items-center justify-center rounded-full bg-primary-50 text-primary-600">
                  <Icon className="size-6" />
                </span>
                <h3 className="mt-4 text-[17px] font-bold">{title}</h3>
                <p className="mt-1.5 text-[14px] leading-6 text-muted">{text}</p>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
