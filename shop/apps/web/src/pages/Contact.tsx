import { useState, type FormEvent } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Clock, Mail, MapPin, Phone, Send } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api } from '@/lib/api';
import { useSettings } from '@/lib/settings';
import { useToast } from '@/store/toast';
import { Breadcrumbs, Field, PageHeader, Spinner, useTitle } from '@/components/ui';

export default function Contact() {
  const { t } = useI18n();
  useTitle(t('nav.contact'));
  const { data: s } = useSettings();
  const toast = useToast();
  const empty = { name: '', email: '', phone: '', subject: '', message: '' };
  const [form, setForm] = useState(empty);
  const send = useMutation({
    mutationFn: () => api('/contact', { method: 'POST', json: form }),
    onSuccess: () => {
      toast({ kind: 'success', message: t('contact.sent') });
      setForm(empty);
    },
    onError: () => toast({ kind: 'error', message: t('common.error') }),
  });
  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [k]: e.target.value }));
  const submit = (e: FormEvent) => {
    e.preventDefault();
    send.mutate();
  };
  const info = [
    { icon: Phone, label: t('contact.phoneLabel'), value: s?.contact_phone, href: s?.contact_phone ? `tel:${s.contact_phone.replace(/\s/g, '')}` : undefined },
    { icon: Mail, label: t('contact.emailLabel'), value: s?.contact_email, href: s?.contact_email ? `mailto:${s.contact_email}` : undefined },
    { icon: MapPin, label: t('contact.addressLabel'), value: s?.contact_address },
    { icon: Clock, label: t('contact.hoursLabel'), value: t('contact.hours') },
  ];
  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('nav.contact') }]} />
      <PageHeader title={t('contact.title')} subtitle={t('contact.subtitle')} />
      <div className="grid gap-8 lg:grid-cols-[1fr_380px]">
        <form onSubmit={submit} className="card grid gap-4 p-6 sm:grid-cols-2 sm:p-8">
          <Field label={t('contact.name')}>
            <input className="input" value={form.name} onChange={set('name')} required minLength={2} />
          </Field>
          <Field label={t('contact.email')}>
            <input className="input" type="email" dir="ltr" value={form.email} onChange={set('email')} required />
          </Field>
          <Field label={t('contact.phone')}>
            <input className="input" type="tel" dir="ltr" value={form.phone} onChange={set('phone')} />
          </Field>
          <Field label={t('contact.subject')}>
            <input className="input" value={form.subject} onChange={set('subject')} />
          </Field>
          <Field label={t('contact.message')} className="sm:col-span-2">
            <textarea className="input" rows={6} value={form.message} onChange={set('message')} required minLength={10} />
          </Field>
          <div className="sm:col-span-2">
            <button type="submit" className="btn-primary" disabled={send.isPending}>
              {send.isPending ? <Spinner className="size-4 text-white" /> : <Send className="size-4 rtl:-scale-x-100" />}
              {t('contact.send')}
            </button>
          </div>
        </form>
        <aside className="space-y-4">
          {info.filter(({ value }) => !!value).map(({ icon: Icon, label, value, href }) => (
            <div key={label} className="card flex items-center gap-4 p-5">
              <span className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary-50 text-primary-600">
                <Icon className="size-5" />
              </span>
              <div>
                <p className="text-xs font-semibold tracking-wide text-muted uppercase">{label}</p>
                {href ? (
                  <a href={href} className="font-display font-semibold text-navy-900 hover:text-primary-600" dir="ltr">
                    {value}
                  </a>
                ) : (
                  <p className="font-display font-semibold text-navy-900">{value}</p>
                )}
              </div>
            </div>
          ))}
        </aside>
      </div>
    </div>
  );
}
