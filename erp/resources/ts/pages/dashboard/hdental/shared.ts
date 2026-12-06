import { nsHttpClient, nsSnackBar } from '~/bootstrap';

declare const ns;

/**
 * H Dental Products — shared helpers for the business pages.
 */

export type BadgeColor = 'blue' | 'green' | 'orange' | 'red' | 'gray' | 'purple' | 'navy' | 'sky';

export interface StatusDescriptor {
    label: string;
    color: BadgeColor;
}

const nbsp = '\u00a0';

/**
 * Formats an amount the Algerian way: "245 750 DA" (decimals only when needed).
 */
export function money( value: number | string | null | undefined, forceDecimals = false ): string {
    const amount = Number( value || 0 );
    const hasCents = Math.round( amount * 100 ) % 100 !== 0;
    const digits = forceDecimals || hasCents ? 2 : 0;
    const formatted = new Intl.NumberFormat( 'fr-FR', {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    }).format( amount ).replace( / | /g, ' ' );

    const symbol = ( ns?.currency?.ns_currency_symbol || 'DA' ).trim();

    return `${formatted}${nbsp}${symbol}`;
}

export function number( value: number | string | null | undefined, digits = 0 ): string {
    return new Intl.NumberFormat( 'fr-FR', {
        minimumFractionDigits: 0,
        maximumFractionDigits: digits,
    }).format( Number( value || 0 ) ).replace( / | /g, ' ' );
}

export function compactMoney( value: number ): string {
    const amount = Number( value || 0 );
    if ( Math.abs( amount ) >= 1_000_000 ) {
        return `${number( amount / 1_000_000, 1 )}M`;
    }
    if ( Math.abs( amount ) >= 1_000 ) {
        return `${number( amount / 1_000, 0 )}k`;
    }
    return number( amount );
}

export function date( value: string | Date | null | undefined, withTime = false ): string {
    if ( ! value ) {
        return '—';
    }
    const parsed = value instanceof Date ? value : new Date( String( value ).replace( ' ', 'T' ) );
    if ( isNaN( parsed.getTime() ) ) {
        return String( value );
    }
    return parsed.toLocaleDateString( 'fr-FR', withTime
        ? { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }
        : { day: '2-digit', month: '2-digit', year: 'numeric' }
    );
}

/**
 * Returns "10:24" for today, "Hier" for yesterday, or a short date otherwise.
 */
export function relativeTime( value: string | null | undefined ): string {
    if ( ! value ) {
        return '—';
    }
    const parsed = new Date( String( value ).replace( ' ', 'T' ) );
    const now = new Date();
    const startOfToday = new Date( now.getFullYear(), now.getMonth(), now.getDate() );
    const startOfYesterday = new Date( startOfToday.getTime() - 86400000 );

    if ( parsed >= startOfToday ) {
        return parsed.toLocaleTimeString( 'fr-FR', { hour: '2-digit', minute: '2-digit' });
    }
    if ( parsed >= startOfYesterday ) {
        return 'Hier';
    }
    return parsed.toLocaleDateString( 'fr-FR', { day: '2-digit', month: 'short' });
}

export function todayIso(): string {
    const d = new Date();
    return `${d.getFullYear()}-${String( d.getMonth() + 1 ).padStart( 2, '0' )}-${String( d.getDate() ).padStart( 2, '0' )}`;
}

export function addDaysIso( days: number, from?: string ): string {
    const d = from ? new Date( from ) : new Date();
    d.setDate( d.getDate() + days );
    return `${d.getFullYear()}-${String( d.getMonth() + 1 ).padStart( 2, '0' )}-${String( d.getDate() ).padStart( 2, '0' )}`;
}

export const quoteStatuses: Record<string, StatusDescriptor> = {
    draft: { label: 'Brouillon', color: 'gray' },
    sent: { label: 'Envoyé', color: 'blue' },
    accepted: { label: 'Accepté', color: 'green' },
    refused: { label: 'Refusé', color: 'red' },
    expired: { label: 'Expiré', color: 'orange' },
    converted: { label: 'Converti', color: 'purple' },
};

export const deliveryStatuses: Record<string, StatusDescriptor> = {
    draft: { label: 'Brouillon', color: 'gray' },
    partial: { label: 'Partielle', color: 'orange' },
    delivered: { label: 'Livrée', color: 'sky' },
    invoiced: { label: 'Facturée', color: 'green' },
    cancelled: { label: 'Annulée', color: 'red' },
};

export const invoiceStatuses: Record<string, StatusDescriptor> = {
    issued: { label: 'Émise', color: 'blue' },
    partially_paid: { label: 'Partiellement payée', color: 'orange' },
    paid: { label: 'Payée', color: 'green' },
    overdue: { label: 'En retard', color: 'red' },
    void: { label: 'Annulée', color: 'gray' },
    refunded: { label: 'Remboursée', color: 'purple' },
};

export const purchaseStatuses: Record<string, StatusDescriptor> = {
    draft: { label: 'Brouillon', color: 'gray' },
    ordered: { label: 'Commandée', color: 'blue' },
    partially_received: { label: 'Réception partielle', color: 'orange' },
    received: { label: 'Reçue', color: 'green' },
    cancelled: { label: 'Annulée', color: 'red' },
};

export const saleStatuses: Record<string, StatusDescriptor> = {
    paid: { label: 'Payée', color: 'green' },
    partial: { label: 'Partiellement payée', color: 'orange' },
    unpaid: { label: 'À encaisser', color: 'red' },
    refunded: { label: 'Remboursée', color: 'purple' },
    void: { label: 'Annulée', color: 'gray' },
};

export const paymentIcons: Record<string, string> = {
    'cash-payment': 'la-money-bill-wave',
    'bank-payment': 'la-university',
    'cheque-payment': 'la-money-check',
    'account-payment': 'la-wallet',
};

export function paymentIcon( identifier: string ): string {
    return paymentIcons[ identifier ] || 'la-credit-card';
}

/**
 * Date range of a quick period: today, yesterday, 7 days, current month.
 */
export function periodRange( key: string ): { from: string; to: string } {
    const today = todayIso();
    switch ( key ) {
        case 'yesterday':
            return { from: addDaysIso( -1 ), to: addDaysIso( -1 ) };
        case 'week':
            return { from: addDaysIso( -6 ), to: today };
        case 'month': {
            const d = new Date();
            return { from: `${d.getFullYear()}-${String( d.getMonth() + 1 ).padStart( 2, '0' )}-01`, to: today };
        }
        default:
            return { from: today, to: today };
    }
}

export function time( value: string | null | undefined ): string {
    if ( ! value ) {
        return '—';
    }
    const parsed = new Date( String( value ).replace( ' ', 'T' ) );
    return isNaN( parsed.getTime() ) ? String( value ) : parsed.toLocaleTimeString( 'fr-FR', { hour: '2-digit', minute: '2-digit' });
}

export function initials( name: string ): string {
    return ( name || '?' ).replace( /^(dr\.?|pr\.?)\s+/i, '' ).split( ' ' ).filter( Boolean ).slice( 0, 2 ).map( part => part[ 0 ] ).join( '' ).toUpperCase();
}

export const stockStatuses: Record<string, StatusDescriptor & { css: string }> = {
    ok: { label: 'OK', color: 'green', css: 'ok' },
    low: { label: 'Faible', color: 'orange', css: 'low' },
    critical: { label: 'Critique', color: 'red', css: 'critical' },
    out: { label: 'Rupture', color: 'red', css: 'critical' },
};

export const webOrderStatuses: Record<string, StatusDescriptor> = {
    pending: { label: 'À traiter', color: 'orange' },
    confirmed: { label: 'Confirmée', color: 'blue' },
    processing: { label: 'En préparation', color: 'navy' },
    shipped: { label: 'Expédiée', color: 'sky' },
    delivered: { label: 'Livrée', color: 'green' },
    cancelled: { label: 'Annulée', color: 'red' },
};

export const webListingStates: Record<string, StatusDescriptor & { icon: string }> = {
    online: { label: 'En ligne', color: 'green', icon: 'las la-check-circle' },
    pending: { label: 'Envoi en attente', color: 'orange', icon: 'las la-clock' },
    error: { label: 'Erreur d\'envoi', color: 'red', icon: 'las la-exclamation-triangle' },
    off: { label: 'Hors ligne', color: 'gray', icon: 'las la-eye-slash' },
};

export const webBadges = [
    { value: 'top', label: 'Meilleure vente' },
    { value: 'new', label: 'Nouveauté' },
    { value: 'promo', label: 'Promotion' },
];

export const webOrderSources: Record<string, StatusDescriptor & { icon: string }> = {
    web: { label: 'Site web', color: 'blue', icon: 'las la-globe' },
    assistant: { label: 'Assistant (site)', color: 'purple', icon: 'las la-robot' },
    whatsapp: { label: 'WhatsApp', color: 'green', icon: 'lab la-whatsapp' },
};

export const conversationStatuses: Record<string, StatusDescriptor> = {
    bot: { label: 'Assistant', color: 'blue' },
    human: { label: 'Conseiller', color: 'purple' },
    closed: { label: 'Clôturée', color: 'gray' },
};

export const chatChannels: Record<string, StatusDescriptor & { icon: string }> = {
    web: { label: 'Site web', color: 'blue', icon: 'las la-globe' },
    whatsapp: { label: 'WhatsApp', color: 'green', icon: 'lab la-whatsapp' },
    test: { label: 'Test', color: 'gray', icon: 'las la-flask' },
};

/**
 * Minimal and safe rendering of chat messages: escapes HTML, then **bold**,
 * *italic*, links and line breaks.
 */
export function renderChat( text: string | null | undefined ): string {
    const escaped = String( text || '' )
        .replace( /&/g, '&amp;' )
        .replace( /</g, '&lt;' )
        .replace( />/g, '&gt;' )
        .replace( /"/g, '&quot;' );

    return escaped
        .replace( /\*\*(.+?)\*\*/g, '<b>$1</b>' )
        .replace( /(^|[\s(])\*([^*\n]+)\*(?=[\s).,!?]|$)/g, '$1<i>$2</i>' )
        .replace( /\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener" class="hd-link">$1</a>' )
        .replace( /(^|\s)(https?:\/\/[^\s<]+)/g, '$1<a href="$2" target="_blank" rel="noopener" class="hd-link">$2</a>' )
        .replace( /^\s*[-•]\s+/gm, '• ' )
        .replace( /\n/g, '<br>' );
}

/**
 * Copies a text and confirms it with a snackbar.
 */
export async function copyText( text: string, message = 'Copié dans le presse-papiers.' ) {
    try {
        await navigator.clipboard.writeText( text );
    } catch ( error ) {
        const area = document.createElement( 'textarea' );
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild( area );
        area.select();
        document.execCommand( 'copy' );
        area.remove();
    }
    notifySuccess( message );
}

export function status( map: Record<string, StatusDescriptor>, key: string ): StatusDescriptor {
    return map[ key ] || { label: key || '—', color: 'gray' };
}

/**
 * Promise wrapper around nsHttpClient (which returns observables).
 */
export function api<T = any>( method: 'get' | 'post' | 'put' | 'delete', url: string, body?: any ): Promise<T> {
    return new Promise( ( resolve, reject ) => {
        const request = method === 'get' || method === 'delete'
            ? ( nsHttpClient as any )[ method ]( url )
            : ( nsHttpClient as any )[ method ]( url, body || {} );

        request.subscribe({
            next: ( result: T ) => resolve( result ),
            error: ( error: any ) => reject( error ),
        });
    });
}

export function errorMessage( error: any, fallback = 'Une erreur est survenue.' ): string {
    return error?.message || error?.data?.message || error?.error?.message || fallback;
}

export function notifyError( error: any, fallback?: string ) {
    nsSnackBar.error( errorMessage( error, fallback ) );
}

export function notifySuccess( message: string ) {
    nsSnackBar.success( message );
}

export function url( path: string ): string {
    const base = ( ns?.base_url || '' ).replace( /\/$/, '' );
    return `${base}${path.startsWith( '/' ) ? path : '/' + path}`;
}

export function debounce<T extends ( ...args: any[] ) => void>( fn: T, wait = 300 ): T {
    let timeout: any;
    return ( function( this: any, ...args: any[] ) {
        clearTimeout( timeout );
        timeout = setTimeout( () => fn.apply( this, args ), wait );
    }) as T;
}

import { createApp, h } from 'vue';
import HdConfirm from './components/HdConfirm.vue';

export interface ConfirmOptions {
    confirmLabel?: string;
    cancelLabel?: string;
    tone?: 'primary' | 'danger';
    icon?: string;
}

function mountDialog( props: Record<string, any> ): Promise<{ confirmed: boolean; value: string }> {
    return new Promise( resolve => {
        const host = document.createElement( 'div' );
        document.body.appendChild( host );
        const app = createApp({
            render: () => h( HdConfirm, {
                ...props,
                onResolve: ( confirmed: boolean, value: string ) => {
                    app.unmount();
                    host.remove();
                    resolve( { confirmed, value } );
                },
            }),
        });
        app.mount( host );
    });
}

/**
 * H Dental confirmation dialog, as a promise.
 */
export async function confirmAction( title: string, message: string, options: ConfirmOptions = {} ): Promise<boolean> {
    const result = await mountDialog( { title, message, ...options } );
    return result.confirmed;
}

/**
 * Confirmation dialog with a text field (reason, note…). Resolves to null when cancelled.
 */
export async function promptAction( title: string, message: string, input: { label: string; placeholder?: string; required?: boolean; multiline?: boolean; value?: string; requiredMessage?: string }, options: ConfirmOptions = {} ): Promise<string | null> {
    const result = await mountDialog( { title, message, input, ...options } );
    return result.confirmed ? result.value : null;
}

export function openPdf( path: string, download = false ) {
    const target = url( path ) + ( download ? ( path.includes( '?' ) ? '&' : '?' ) + 'download=1' : '' );
    window.open( target, '_blank' );
}
