import { Link } from 'react-router-dom';
import { useI18n } from '@/i18n';
import { Arrow, useTitle } from '@/components/ui';

export default function NotFound() {
  const { t } = useI18n();
  useTitle(t('common.notFoundTitle'));
  return (
    <div className="container-x flex flex-col items-center py-24 text-center">
      <p className="text-gradient font-display text-[96px] leading-none font-extrabold">404</p>
      <h1 className="mt-4 text-3xl font-bold">{t('common.notFoundTitle')}</h1>
      <p className="mt-3 max-w-md text-muted">{t('common.notFoundText')}</p>
      <Link to="/" className="btn-primary mt-8">
        {t('common.backHome')}
        <Arrow />
      </Link>
    </div>
  );
}
