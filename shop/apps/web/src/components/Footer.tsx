import { Link, NavLink } from 'react-router-dom';
import { useI18n } from '@/i18n';
import { cx } from '@/lib/format';
import { useSettings } from '@/lib/settings';
import { NAV, MobileLangs } from './Header';
import { Logo } from './Logo';
import { FacebookIcon, InstagramIcon, YoutubeIcon } from './Social';

export function Footer() {
  const { t } = useI18n();
  const { data: s } = useSettings();
  const year = new Date().getFullYear();
  const socials = [
    { href: s?.facebook_url, label: 'Facebook', Icon: FacebookIcon },
    { href: s?.instagram_url, label: 'Instagram', Icon: InstagramIcon },
    { href: s?.youtube_url, label: 'YouTube', Icon: YoutubeIcon },
  ];
  return (
    <footer className="relative overflow-hidden bg-gradient-to-b from-white to-[#f6f9fe]">
      {/* faint contour lines like the mockup */}
      <svg className="pointer-events-none absolute inset-x-0 top-0 h-full w-full opacity-[0.35]" preserveAspectRatio="none" viewBox="0 0 1440 200" aria-hidden="true">
        {[0, 1, 2, 3, 4].map((i) => (
          <path key={i} d={`M500 ${200 - i * 6} C 760 ${40 - i * 4}, 1000 ${30 + i * 6}, 1440 ${120 - i * 10}`} fill="none" stroke="#cfebf6" strokeWidth="1" />
        ))}
      </svg>
      <div className="container-x relative">
        <div className="flex flex-col gap-8 pt-7 pb-6 lg:flex-row lg:items-center">
          <Logo className="shrink-0" />
          <nav className="flex flex-wrap gap-x-10 gap-y-3 lg:ms-[74px]" aria-label="Footer">
            {NAV.map((n) => (
              <NavLink key={n.to} to={n.to} end={n.end} className={({ isActive }) => cx('font-display text-[13.5px] transition hover:text-primary-600', isActive ? 'font-semibold text-navy-900' : 'text-navy-700/90')}>
                {t(n.key)}
              </NavLink>
            ))}
          </nav>
          <div className="flex items-center gap-8 lg:ms-auto">
            <MobileLangs />
            <div className="flex items-center gap-4">
              {socials.filter(({ href }) => !!href).map(({ href, label, Icon }) => (
                <a key={label} href={href} target="_blank" rel="noreferrer" aria-label={label} className="text-navy-900 transition hover:text-primary-600">
                  <Icon className="size-[19px]" />
                </a>
              ))}
            </div>
          </div>
        </div>
        <div className="flex flex-col gap-2 pb-7 text-[12.5px] sm:flex-row sm:items-center sm:justify-between">
          <p className="text-navy-700/90">
            © {year} H Dental Products. {t('footer.rights')}
            <span className="mx-2 text-subtle">·</span>
            <Link to="/marques" className="hover:text-primary-600">{t('nav.brands')}</Link>
            <span className="mx-2 text-subtle">·</span>
            <Link to="/suivi" className="hover:text-primary-600">{t('nav.trackOrder')}</Link>
          </p>
          <p className="font-display text-[12.5px] font-medium text-navy-900">{t('footer.tagline')}</p>
        </div>
      </div>
    </footer>
  );
}
