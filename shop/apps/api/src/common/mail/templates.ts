// Transactional e-mail templates (FR / AR / EN). Table layout and inline styles only, so they render in Gmail,
// Outlook and phone mail apps alike.
import type { Locale } from '../util.js';

export interface Rendered {
  subject: string;
  html: string;
  text: string;
}

export interface BrandInfo {
  appName: string;
  siteUrl: string;
  contactEmail?: string;
  contactPhone?: string;
}

interface OrderLike {
  number: string;
  status: string;
  customer: { fullName: string; email: string | null; phone: string; company: string | null };
  shipping: { country: string; wilaya: string; commune: string | null; address: string };
  paymentMethod: 'cod' | 'bank_transfer';
  notes: string | null;
  subtotal: number | null;
  shippingFee: number | null;
  total: number | null;
  pricesHidden?: boolean;
  items: { name: string; sku: string; quantity: number; unitPrice: number | null; lineTotal: number | null }[];
}

const C = {
  bg: '#eef4fd',
  card: '#ffffff',
  navy: '#0b1f4d',
  text: '#33466e',
  muted: '#6c82ad',
  line: '#e3ecfb',
  primary: '#0f96c7',
  soft: '#f3f8ff',
};

const esc = (s: unknown) =>
  String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);

const group = (n: number) => Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0');
const money = (n: number | null, l: Locale) => `${group(n ?? 0)}\u00a0${l === 'ar' ? 'د.ج' : 'DA'}`;
/** Keeps numbers, references and Latin text in reading order inside Arabic e-mails. */
const ltr = (html: string, wrap = false) => `<span dir="ltr" style="unicode-bidi:embed${wrap ? '' : ';white-space:nowrap'}">${html}</span>`;
const m = (n: number | null, l: Locale) => ltr(money(n, l));

const STATUS: Record<Locale, Record<string, string>> = {
  fr: { pending: 'En attente', confirmed: 'Confirmée', processing: 'En préparation', shipped: 'Expédiée', delivered: 'Livrée', cancelled: 'Annulée' },
  ar: { pending: 'قيد الانتظار', confirmed: 'مؤكد', processing: 'قيد التحضير', shipped: 'تم الشحن', delivered: 'تم التوصيل', cancelled: 'ملغى' },
  en: { pending: 'Pending', confirmed: 'Confirmed', processing: 'Processing', shipped: 'Shipped', delivered: 'Delivered', cancelled: 'Cancelled' },
};
const PAYMENT: Record<Locale, Record<string, string>> = {
  fr: { cod: 'Paiement à la livraison', bank_transfer: 'Virement bancaire / CCP' },
  ar: { cod: 'الدفع عند الاستلام', bank_transfer: 'تحويل بنكي / CCP' },
  en: { cod: 'Cash on delivery', bank_transfer: 'Bank transfer / CCP' },
};

const T = {
  fr: {
    footer: 'Vous recevez cet e-mail suite à une action sur votre compte ou une commande.',
    hello: (n: string) => `Bonjour ${n},`,
    resetSubject: (code: string) => `${code} est votre code de réinitialisation`,
    resetIntro: 'Vous avez demandé à réinitialiser le mot de passe de votre compte. Saisissez ce code sur la page de réinitialisation :',
    resetExpiry: (m: number) => `Ce code expire dans ${m} minutes et ne peut être utilisé qu'une seule fois.`,
    resetIgnore: "Si vous n'êtes pas à l'origine de cette demande, ignorez simplement cet e-mail : votre mot de passe reste inchangé.",
    changedSubject: 'Votre mot de passe a été modifié',
    changedBody: 'Le mot de passe de votre compte vient d’être modifié. Toutes les autres sessions ont été déconnectées.',
    changedWarn: "Si vous n'êtes pas à l'origine de ce changement, contactez-nous immédiatement.",
    orderSubject: (n: string) => `Commande ${n} reçue`,
    orderIntro: (n: string) => `Merci pour votre commande ! Nous avons bien reçu la commande <b>${n}</b>. Notre équipe vous contactera très prochainement pour confirmer la livraison.`,
    orderIntroText: (n: string) => `Merci pour votre commande ! Nous avons bien reçu la commande ${n}. Notre équipe vous contactera très prochainement pour confirmer la livraison.`,
    statusSubject: (n: string, s: string) => `Commande ${n} : ${s}`,
    statusIntro: (n: string, s: string) => `Le statut de votre commande <b>${n}</b> est maintenant : <b>${s}</b>.`,
    statusIntroText: (n: string, s: string) => `Le statut de votre commande ${n} est maintenant : ${s}.`,
    note: 'Message de notre équipe',
    product: 'Produit',
    qty: 'Qté',
    total: 'Total',
    subtotal: 'Sous-total',
    pricesOnRequest: 'Les prix et le total vous seront confirmés par notre équipe.',
    shipping: 'Livraison',
    free: 'Gratuite',
    shipTo: 'Livraison à',
    payment: 'Paiement',
    bank: 'Coordonnées bancaires',
    track: 'Suivre ma commande',
    questions: 'Une question ? Répondez à cet e-mail ou contactez-nous',
  },
  ar: {
    footer: 'تلقيت هذه الرسالة إثر إجراء على حسابك أو طلبك.',
    hello: (n: string) => `مرحباً ${n}،`,
    resetSubject: (code: string) => `${code} هو رمز إعادة تعيين كلمة المرور`,
    resetIntro: 'طلبت إعادة تعيين كلمة مرور حسابك. أدخل هذا الرمز في صفحة إعادة التعيين:',
    resetExpiry: (m: number) => `تنتهي صلاحية هذا الرمز خلال ${m} دقيقة ولا يمكن استخدامه إلا مرة واحدة.`,
    resetIgnore: 'إذا لم تطلب ذلك، تجاهل هذه الرسالة: كلمة مرورك لم تتغير.',
    changedSubject: 'تم تغيير كلمة المرور',
    changedBody: 'تم تغيير كلمة مرور حسابك للتو، وتم تسجيل الخروج من جميع الجلسات الأخرى.',
    changedWarn: 'إذا لم تقم بهذا التغيير، تواصل معنا فوراً.',
    orderSubject: (n: string) => `تم استلام الطلب ${n}`,
    orderIntro: (n: string) => `شكراً لطلبك! استلمنا الطلب <b>${n}</b>. سيتصل بك فريقنا قريباً لتأكيد التوصيل.`,
    orderIntroText: (n: string) => `شكراً لطلبك! استلمنا الطلب ${n}. سيتصل بك فريقنا قريباً لتأكيد التوصيل.`,
    statusSubject: (n: string, s: string) => `الطلب ${n}: ${s}`,
    statusIntro: (n: string, s: string) => `حالة طلبك <b>${n}</b> الآن: <b>${s}</b>.`,
    statusIntroText: (n: string, s: string) => `حالة طلبك ${n} الآن: ${s}.`,
    note: 'رسالة من فريقنا',
    product: 'المنتج',
    qty: 'الكمية',
    total: 'المجموع',
    subtotal: 'المجموع الفرعي',
    pricesOnRequest: 'سيؤكد لكم فريقنا الأسعار والمبلغ الإجمالي.',
    shipping: 'التوصيل',
    free: 'مجاني',
    shipTo: 'التوصيل إلى',
    payment: 'الدفع',
    bank: 'المعلومات البنكية',
    track: 'تتبع طلبي',
    questions: 'لديك سؤال؟ رد على هذه الرسالة أو تواصل معنا',
  },
  en: {
    footer: 'You are receiving this e-mail because of an action on your account or an order.',
    hello: (n: string) => `Hello ${n},`,
    resetSubject: (code: string) => `${code} is your password reset code`,
    resetIntro: 'You asked to reset the password of your account. Enter this code on the reset page:',
    resetExpiry: (m: number) => `This code expires in ${m} minutes and can only be used once.`,
    resetIgnore: "If you didn't ask for this, just ignore this e-mail: your password stays the same.",
    changedSubject: 'Your password was changed',
    changedBody: 'The password of your account was just changed, and every other session was signed out.',
    changedWarn: "If you didn't make this change, contact us right away.",
    orderSubject: (n: string) => `Order ${n} received`,
    orderIntro: (n: string) => `Thank you for your order! We have received order <b>${n}</b>. Our team will contact you shortly to confirm delivery.`,
    orderIntroText: (n: string) => `Thank you for your order! We have received order ${n}. Our team will contact you shortly to confirm delivery.`,
    statusSubject: (n: string, s: string) => `Order ${n}: ${s}`,
    statusIntro: (n: string, s: string) => `Your order <b>${n}</b> is now: <b>${s}</b>.`,
    statusIntroText: (n: string, s: string) => `Your order ${n} is now: ${s}.`,
    note: 'Message from our team',
    product: 'Product',
    qty: 'Qty',
    total: 'Total',
    subtotal: 'Subtotal',
    pricesOnRequest: 'Our team will confirm the prices and the total with you.',
    shipping: 'Shipping',
    free: 'Free',
    shipTo: 'Ship to',
    payment: 'Payment',
    bank: 'Bank details',
    track: 'Track my order',
    questions: 'Questions? Reply to this e-mail or contact us',
  },
} satisfies Record<Locale, Record<string, unknown>>;

function layout(l: Locale, brand: BrandInfo, preheader: string, body: string): string {
  const dir = l === 'ar' ? 'rtl' : 'ltr';
  const align = l === 'ar' ? 'right' : 'left';
  const contact = [brand.contactPhone, brand.contactEmail].filter(Boolean).map((x) => ltr(esc(x))).join(' · ');
  return `<!doctype html>
<html lang="${l}" dir="${dir}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light"><title>${esc(brand.appName)}</title></head>
<body style="margin:0;padding:0;background:${C.bg};-webkit-text-size-adjust:100%">
<span style="display:none!important;visibility:hidden;opacity:0;height:0;width:0;overflow:hidden">${esc(preheader)}</span>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:${C.bg}">
<tr><td align="center" style="padding:32px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px">
<tr><td style="padding:0 8px 18px;text-align:${align}" dir="ltr">
  <a href="${esc(brand.siteUrl)}" style="text-decoration:none;font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:800;letter-spacing:3px;color:${C.navy}">
  <span style="display:inline-block;width:10px;height:10px;border-radius:3px;background:${C.primary};margin-right:8px"></span>H DENTAL <span style="color:${C.primary}">PRODUCTS</span></a>
</td></tr>
<tr><td dir="${dir}" style="background:${C.card};border-radius:20px;border:1px solid ${C.line};padding:36px 32px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:${C.text};text-align:${align}">
${body}
</td></tr>
<tr><td dir="${dir}" style="padding:20px 8px 0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:${C.muted};text-align:center">
  ${esc(brand.appName)}${contact ? ` · ${contact}` : ''}<br>${esc(T[l].footer)}
</td></tr>
</table></td></tr></table></body></html>`;
}

const h1 = (s: string) => `<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:${C.navy}">${s}</h1>`;
const p = (s: string, extra = '') => `<p style="margin:0 0 14px;${extra}">${s}</p>`;
const button = (href: string, label: string) =>
  `<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0 6px"><tr><td style="border-radius:999px;background:${C.primary}">
  <a href="${esc(href)}" style="display:inline-block;padding:13px 28px;font-weight:700;font-size:15px;color:#ffffff;text-decoration:none;border-radius:999px">${esc(label)}</a></td></tr></table>`;

export function resetCodeEmail(l: Locale, brand: BrandInfo, name: string, code: string, minutes: number): Rendered {
  const t = T[l];
  const html = layout(
    l,
    brand,
    t.resetExpiry(minutes),
    `${h1(esc(t.hello(name)))}${p(esc(t.resetIntro))}
<div dir="ltr" style="margin:22px 0;padding:18px;border-radius:14px;background:${C.soft};border:1px dashed #b9d2fb;text-align:center;font-family:'Courier New',monospace;font-size:34px;font-weight:700;letter-spacing:10px;color:${C.navy}">${esc(code)}</div>
${p(esc(t.resetExpiry(minutes)), `font-size:14px;color:${C.muted}`)}${p(esc(t.resetIgnore), `font-size:14px;color:${C.muted};margin:0`)}`,
  );
  const text = `${t.hello(name)}\n\n${t.resetIntro}\n\n    ${code}\n\n${t.resetExpiry(minutes)}\n${t.resetIgnore}\n\n${brand.appName}`;
  return { subject: t.resetSubject(code), html, text };
}

export function passwordChangedEmail(l: Locale, brand: BrandInfo, name: string): Rendered {
  const t = T[l];
  const html = layout(
    l,
    brand,
    t.changedBody,
    `${h1(esc(t.changedSubject))}${p(esc(t.hello(name)))}${p(esc(t.changedBody))}${p(esc(t.changedWarn), 'margin:0;font-weight:700')}`,
  );
  return { subject: t.changedSubject, html, text: `${t.hello(name)}\n\n${t.changedBody}\n${t.changedWarn}\n\n${brand.appName}` };
}

function orderTable(l: Locale, o: OrderLike): { html: string; text: string } {
  const t = T[l];
  if (o.pricesHidden || o.total === null) return quantitiesTable(l, o);
  const end = l === 'ar' ? 'left' : 'right';
  const rows = o.items
    .map(
      (i) => `<tr>
  <td style="padding:12px 0;border-bottom:1px solid ${C.line}"><b style="color:${C.navy}">${esc(i.name)}</b><br><span style="font-size:12px;color:${C.muted}">${ltr(esc(i.sku))} · ${m(i.unitPrice, l)}</span></td>
  <td style="padding:12px 8px;border-bottom:1px solid ${C.line};text-align:center;white-space:nowrap">× ${i.quantity}</td>
  <td style="padding:12px 0;border-bottom:1px solid ${C.line};text-align:${end};white-space:nowrap;font-weight:700;color:${C.navy}">${m(i.lineTotal, l)}</td></tr>`,
    )
    .join('');
  const line = (label: string, value: string, strong = false) =>
    `<tr><td colspan="2" style="padding:6px 0;${strong ? `font-size:17px;font-weight:700;color:${C.navy}` : ''}">${esc(label)}</td><td style="padding:6px 0;text-align:${end};white-space:nowrap;${strong ? `font-size:17px;font-weight:700;color:${C.primary}` : ''}">${value}</td></tr>`;
  const html = `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;font-size:14px">
<tr><th style="text-align:${l === 'ar' ? 'right' : 'left'};padding:0 0 8px;font-size:12px;color:${C.muted};text-transform:uppercase;border-bottom:1px solid ${C.line}">${esc(t.product)}</th>
<th style="padding:0 8px 8px;font-size:12px;color:${C.muted};text-transform:uppercase;border-bottom:1px solid ${C.line}">${esc(t.qty)}</th>
<th style="text-align:${end};padding:0 0 8px;font-size:12px;color:${C.muted};text-transform:uppercase;border-bottom:1px solid ${C.line}">${esc(t.total)}</th></tr>
${rows}
${line(t.subtotal, m(o.subtotal, l))}${line(t.shipping, o.shippingFee ? m(o.shippingFee, l) : esc(t.free))}${line(t.total, m(o.total, l), true)}
</table>`;
  const text =
    o.items.map((i) => `- ${i.name} (${i.sku}) x${i.quantity}: ${money(i.lineTotal, l)}`).join('\n') +
    `\n${t.subtotal}: ${money(o.subtotal, l)}\n${t.shipping}: ${o.shippingFee ? money(o.shippingFee, l) : t.free}\n${t.total}: ${money(o.total, l)}`;
  return { html, text };
}

/** Order lines without amounts (the shop hides its prices: the team confirms them by phone). */
function quantitiesTable(l: Locale, o: OrderLike): { html: string; text: string } {
  const t = T[l];
  const end = l === 'ar' ? 'left' : 'right';
  const rows = o.items
    .map(
      (i) => `<tr>
  <td style="padding:12px 0;border-bottom:1px solid ${C.line}"><b style="color:${C.navy}">${esc(i.name)}</b><br><span style="font-size:12px;color:${C.muted}">${ltr(esc(i.sku))}</span></td>
  <td style="padding:12px 0;border-bottom:1px solid ${C.line};text-align:${end};white-space:nowrap">× ${i.quantity}</td></tr>`,
    )
    .join('');
  const html = `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;font-size:14px">
${rows}
<tr><td colspan="2" style="padding:12px 0 0;color:${C.muted}">${esc(t.pricesOnRequest)}</td></tr>
</table>`;
  const text = o.items.map((i) => `- ${i.name} (${i.sku}) x${i.quantity}`).join('\n') + `\n${t.pricesOnRequest}`;
  return { html, text };
}

function address(o: OrderLike): string {
  return [o.customer.fullName, o.customer.company, o.shipping.address, [o.shipping.commune, o.shipping.wilaya].filter(Boolean).join(', '), o.shipping.country !== 'DZ' ? o.shipping.country : '', o.customer.phone]
    .filter(Boolean)
    .join('\n');
}

const trackUrl = (brand: BrandInfo, o: OrderLike) => `${brand.siteUrl}/suivi?number=${encodeURIComponent(o.number)}`;

export function orderConfirmationEmail(l: Locale, brand: BrandInfo, o: OrderLike, bankDetails?: string): Rendered {
  const t = T[l];
  const table = orderTable(l, o);
  const box = (title: string, body: string) =>
    `<td valign="top" style="padding:14px 16px;background:${C.soft};border-radius:12px;font-size:14px"><div style="font-size:12px;color:${C.muted};text-transform:uppercase;margin-bottom:4px">${esc(title)}</div>${body}</td>`;
  const bank =
    o.paymentMethod === 'bank_transfer' && bankDetails
      ? `<div style="margin-top:14px;padding:14px 16px;border-radius:12px;border:1px solid ${C.line};font-size:14px"><b style="color:${C.navy}">${esc(t.bank)}</b><br>${esc(bankDetails).replace(/\n/g, '<br>')}</div>`
      : '';
  const html = layout(
    l,
    brand,
    t.orderIntroText(o.number),
    `${h1(esc(t.hello(o.customer.fullName)))}${p(t.orderIntro(ltr(esc(o.number))))}${table.html}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
${box(t.shipTo, address(o).split('\n').map((x) => ltr(esc(x), true)).join('<br>'))}<td style="width:12px"></td>${box(t.payment, esc(PAYMENT[l][o.paymentMethod]))}
</tr></table>${bank}
${button(trackUrl(brand, o), t.track)}
${p(`${esc(t.questions)}${brand.contactPhone ? ` : ${ltr(esc(brand.contactPhone))}` : ''}.`, `font-size:13px;color:${C.muted};margin:14px 0 0`)}`,
  );
  const text = `${t.hello(o.customer.fullName)}\n\n${t.orderIntroText(o.number)}\n\n${table.text}\n\n${t.shipTo}:\n${address(o)}\n\n${t.payment}: ${PAYMENT[l][o.paymentMethod]}${
    o.paymentMethod === 'bank_transfer' && bankDetails ? `\n${t.bank}: ${bankDetails}` : ''
  }\n\n${t.track}: ${trackUrl(brand, o)}\n\n${brand.appName}`;
  return { subject: t.orderSubject(o.number), html, text };
}

export function orderStatusEmail(l: Locale, brand: BrandInfo, o: OrderLike, note?: string | null): Rendered {
  const t = T[l];
  const status = STATUS[l][o.status] ?? o.status;
  const noteHtml = note
    ? `<div style="margin:6px 0 4px;padding:14px 16px;background:${C.soft};border-radius:12px;font-size:14px"><div style="font-size:12px;color:${C.muted};text-transform:uppercase;margin-bottom:4px">${esc(t.note)}</div>${esc(note).replace(/\n/g, '<br>')}</div>`
    : '';
  const html = layout(
    l,
    brand,
    t.statusIntroText(o.number, status),
    `${h1(esc(t.hello(o.customer.fullName)))}${p(t.statusIntro(ltr(esc(o.number)), esc(status)))}${noteHtml}${button(trackUrl(brand, o), t.track)}`,
  );
  const text = `${t.hello(o.customer.fullName)}\n\n${t.statusIntroText(o.number, status)}${note ? `\n\n${t.note}: ${note}` : ''}\n\n${t.track}: ${trackUrl(brand, o)}\n\n${brand.appName}`;
  return { subject: t.statusSubject(o.number, status), html, text };
}

/** Alert to the shop owner (always in French, like the back office). */
export function adminNewOrderEmail(brand: BrandInfo, o: OrderLike, adminUrl: string): Rendered {
  const table = orderTable('fr', o);
  const html = layout(
    'fr',
    brand,
    `${o.customer.fullName} · ${money(o.total, 'fr')}`,
    `${h1(`Nouvelle commande ${esc(o.number)}`)}
${p(`<b style="color:${C.navy}">${esc(o.customer.fullName)}</b>${o.customer.company ? ` · ${esc(o.customer.company)}` : ''}<br>${esc(o.customer.phone)}${o.customer.email ? ` · ${esc(o.customer.email)}` : ''}<br>${esc([o.shipping.address, o.shipping.commune, o.shipping.wilaya].filter(Boolean).join(', '))}`)}
${p(`Paiement : <b>${esc(PAYMENT.fr[o.paymentMethod])}</b>`)}${o.notes ? p(`Note du client : ${esc(o.notes)}`) : ''}
${table.html}${button(adminUrl, 'Ouvrir la commande')}`,
  );
  const text = `Nouvelle commande ${o.number}\n\n${address(o)}\n${o.customer.email ?? ''}\nPaiement : ${PAYMENT.fr[o.paymentMethod]}${o.notes ? `\nNote : ${o.notes}` : ''}\n\n${table.text}\n\n${adminUrl}`;
  return { subject: `🛒 Nouvelle commande ${o.number} · ${money(o.total, 'fr')}`, html, text };
}

export function adminContactEmail(brand: BrandInfo, m: { name: string; email: string; phone?: string; subject?: string; message: string }, adminUrl: string): Rendered {
  const html = layout(
    'fr',
    brand,
    m.message.slice(0, 120),
    `${h1(`Nouveau message${m.subject ? ` : ${esc(m.subject)}` : ''}`)}
${p(`<b style="color:${C.navy}">${esc(m.name)}</b><br>${esc(m.email)}${m.phone ? ` · ${esc(m.phone)}` : ''}`)}
<div style="padding:16px;background:${C.soft};border-radius:12px;white-space:pre-wrap">${esc(m.message)}</div>
${p('Répondez directement à cet e-mail pour écrire au client.', `font-size:13px;color:${C.muted};margin:16px 0 0`)}${button(adminUrl, 'Voir dans le back-office')}`,
  );
  return {
    subject: `✉️ Message de ${m.name}${m.subject ? ` : ${m.subject}` : ''}`,
    html,
    text: `${m.name} <${m.email}>${m.phone ? ` · ${m.phone}` : ''}\n${m.subject ?? ''}\n\n${m.message}\n\n${adminUrl}`,
  };
}
