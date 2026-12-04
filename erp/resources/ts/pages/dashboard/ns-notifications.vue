<template>
    <div id="notificaton-wrapper" class="relative">
        <button type="button" id="notification-button" @click="visible = !visible" :aria-expanded="visible ? 'true' : 'false'" :aria-label="__( 'Notifications' )" :class="{ 'is-open': visible }" class="hd-icon-btn hd-bell">
            <i class="las la-bell"></i>
            <span v-if="notifications.length > 0" class="hd-bell-count">{{ nsNumberAbbreviate( notifications.length, 'abbreviate' ) }}</span>
        </button>
        <div v-if="visible" id="notification-center" class="hd-notify-panel" role="dialog" :aria-label="__( 'Notifications' )">
            <div class="hd-notify-head">
                <div>
                    <p class="hd-notify-title">{{ __( 'Notifications' ) }}</p>
                    <p class="hd-notify-subtitle">{{ notifications.length > 0 ? notifications.length + ' ' + ( notifications.length > 1 ? __( 'non lues' ) : __( 'non lue' ) ) : __( 'Tout est à jour' ) }}</p>
                </div>
                <div class="flex items-center gap-1">
                    <button v-if="notifications.length > 0" type="button" class="hd-btn sm ghost" @click="deleteAll()">{{ __( 'Tout effacer' ) }}</button>
                    <button type="button" class="hd-btn icon sm ghost" @click="visible = false" :aria-label="__( 'Fermer' )"><i class="las la-times"></i></button>
                </div>
            </div>
            <div class="hd-notify-list hd-scroll">
                <div v-for="notification of notifications" :key="notification.id" class="hd-notify-item" :class="{ 'is-link': notification.actions === null && notification.url && notification.url !== 'url' }" @click="triggerLink( notification )">
                    <span class="hd-notify-icon" :class="toneFor( notification )"><i class="las" :class="iconFor( notification )"></i></span>
                    <div class="min-w-0 flex-auto">
                        <div class="flex items-start justify-between gap-2">
                            <p class="hd-notify-item-title">{{ notification.title }}</p>
                            <button type="button" class="hd-notify-dismiss" @click="closeNotice( $event, notification )" :aria-label="__( 'Ignorer' )"><i class="las la-times"></i></button>
                        </div>
                        <p class="hd-notify-item-text">{{ notification.description }}</p>
                        <div class="flex items-center justify-between gap-2 mt-2">
                            <div class="flex flex-wrap gap-1.5">
                                <button v-for="( action, index ) of ( notification.actions || [] )" :key="index" type="button" class="hd-btn sm soft" @click.stop="executeAsync( action, notification )">{{ action.label }}</button>
                            </div>
                            <span class="hd-notify-time">{{ ago( notification.updated_at ) }}</span>
                        </div>
                    </div>
                </div>
                <div v-if="notifications.length === 0" class="hd-notify-empty">
                    <span class="hd-notify-empty-icon"><i class="las la-check"></i></span>
                    <p class="font-semibold hd-navy">{{ __( 'Aucune notification' ) }}</p>
                    <p class="text-[13px] hd-muted">{{ __( 'Les alertes de stock et les événements importants apparaîtront ici.' ) }}</p>
                </div>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import { nsHttpClient, nsSnackBar } from '~/bootstrap';
import { __ } from '~/libraries/lang';
import nsPosConfirmPopupVue from '~/popups/ns-pos-confirm-popup.vue';
import nsCloseButton from '~/components/ns-close-button.vue';
import { nsNumberAbbreviate } from '~/filters/currency';
import { timespan } from '~/libraries/timespan';
import NsButton from '~/components/ns-button.vue';
import { nsConfirmPopup } from '~/components/components';
import { StatusResponse } from '~/status-response';

declare const Echo;
declare const ns;
declare const Popup;

export default {
    name: 'ns-notifications',
    data() {
        return {
            notifications: [],
            visible: false,
            socketEnabled: false,
            interval: null,
        }
    },
    components: {
        nsCloseButton,
        NsButton,
    },
    mounted() {
        document.addEventListener( 'click', this.checkClickedItem );

        /**
         * if Reverb is connected, there is no need to
         * continusly check for notifications
         */
        if ( typeof Echo === 'undefined' ) {
            this.interval   =   setInterval( () => {
                this.loadNotifications();
            }, 15000 );
        } else {
            this.interval   =   setInterval( () => {
                this.socketEnabled  =   Echo.connector.pusher.connection.state === 'connected';
            }, 1000 );

            Echo.private( `App.User.${ns.user.attributes.user_id}` )
                .listen( 'NotificationUpdatedEvent', ( NotificationUpdatedEvent ) => {
                    this.pushNotificationIfNew( NotificationUpdatedEvent.notification );
                })
                .listen( 'NotificationCreatedEvent', ( NotificationCreatedEvent ) => {
                    this.pushNotificationIfNew( NotificationCreatedEvent.notification );
                })
                .listen( 'NotificationDeletedEvent', ( NotificationDeletedEvent ) => {
                    this.deleteNotificationIfExists( NotificationDeletedEvent.notification );
                });
        }

        this.loadNotifications();
    },
    unmounted() {
        clearInterval( this.interval );
    },
    methods: {
        __,
        timespan,
        nsNumberAbbreviate,
        executeAsync( action, notification ) {
            Popup.show( nsConfirmPopup, {
                title: __( 'Confirm Your Action' ),
                message: action.message || __( 'Are you sure you want to perform this action ?' ),
                onAction: ( hasConfirmed ) => {
                    if ( hasConfirmed ) {
                        const verb =   action.data === undefined ? 'get' : 'post';

                        /**
                         * We'll keep the reference of the notification
                         * so that after the Async operation, the notification
                         * are pulled from the server.
                         */
                        const separator = action.url.includes('?') ? '&' : '?';
                        const urlWithNotification = `${action.url}${separator}notification_id=${notification.id}`;

                        nsHttpClient[ verb ]( urlWithNotification, action.data )
                            .subscribe({
                                next: (result: StatusResponse ) => {
                                    nsSnackBar.success( result.message );
                                    this.loadNotifications();
                                },
                                error: (error) => {
                                    nsSnackBar.error( error.message );
                                }
                            })
                    }
                }
            })
        },
        pushNotificationIfNew( notification ) {
            const exists     =   this.notifications.filter( _notification => _notification.id === notification.id ).length > 0;

            if ( ! exists ) {
                this.notifications.unshift( notification );
            }
        },
        deleteNotificationIfExists( notification ) {
            const exists     =   this.notifications.filter( _notification => _notification.id === notification.id );

            if ( exists.length > 0 ) {
                const index     =   this.notifications.indexOf( exists[0] );
                this.notifications.splice( index, 1 );
            }
        },
        deleteAll() {
            Popup.show( nsPosConfirmPopupVue, {
                title: __( 'Confirm Your Action' ),
                message: __( 'Would you like to clear all the notifications ?' ),
                onAction: ( action ) => {
                    if ( action ) {
                        nsHttpClient.delete( `/api/notifications/all` )
                            .subscribe({
                                next: (result: StatusResponse ) => {
                                    nsSnackBar.success( result.message );
                                    this.loadNotifications();
                                },
                                error: (error) => {
                                    nsSnackBar.error( error.message );
                                }
                            })
                    }
                }
            })
        },
        checkClickedItem( event ) {
            let clickChildrens;

            if ( document.getElementById( 'notification-center' ) ) {
                clickChildrens        =   document.getElementById( 'notification-center' ).contains( event.srcElement );
            } else {
                clickChildrens        =   false;
            }
            
            const isNotificationButton  =   document.getElementById( 'notification-button' )?.contains( event.srcElement );

            if ( ! clickChildrens && ! isNotificationButton && this.visible ) {
                this.visible    =   false;
            }
        },

        loadNotifications() {
            nsHttpClient.get( '/api/notifications' )
                .subscribe({
                    next: notifications => {
                        this.notifications  =   notifications;
                    },
                    error: error => {
                        nsSnackBar.error( error?.message || __( 'An unexpected error occurred.' ) );
                    }
                })
        },

        ago( value: string ) {
            const parsed = new Date( String( value || '' ).replace( ' ', 'T' ) );
            if ( isNaN( parsed.getTime() ) ) {
                return '';
            }
            const minutes = Math.max( 0, Math.round( ( Date.now() - parsed.getTime() ) / 60000 ) );
            if ( minutes < 1 ) return 'à l\'instant';
            if ( minutes < 60 ) return `il y a ${minutes} min`;
            const hours = Math.round( minutes / 60 );
            if ( hours < 24 ) return `il y a ${hours} h`;
            const days = Math.round( hours / 24 );
            if ( days < 30 ) return `il y a ${days} j`;
            return parsed.toLocaleDateString( 'fr-FR', { day: '2-digit', month: 'short' } );
        },
        iconFor( notification ) {
            const key = `${notification.identifier || ''} ${notification.title || ''}`.toLowerCase();
            if ( key.includes( 'stock' ) ) return 'la-box';
            if ( key.includes( 'expir' ) || key.includes( 'péremption' ) ) return 'la-hourglass-half';
            if ( key.includes( 'paiement' ) || key.includes( 'payment' ) || key.includes( 'factur' ) ) return 'la-file-invoice-dollar';
            if ( notification.source === 'system' ) return 'la-cog';
            return 'la-bell';
        },
        toneFor( notification ) {
            const key = `${notification.identifier || ''} ${notification.title || ''}`.toLowerCase();
            if ( key.includes( 'rupture' ) || key.includes( 'out of stock' ) || key.includes( 'expir' ) ) return 'red';
            if ( key.includes( 'stock' ) ) return 'orange';
            if ( notification.source === 'system' ) return 'gray';
            return 'blue';
        },
        triggerLink( notification ) {
            if ( notification.url && notification.url !== 'url' && notification.actions === null ) {
                const isExternal = /^https?:\/\//.test( notification.url ) && ! notification.url.startsWith( window.location.origin );
                return isExternal ? window.open( notification.url, '_blank', 'noopener' ) : ( window.location.href = notification.url );
            }
        },

        closeNotice( event, notification ) {
            nsHttpClient.delete( `/api/notifications/${notification.id}` )
                .subscribe({
                    next: result => {
                        if ( ! this.socketEnabled ) {
                            this.loadNotifications();
                        }
                    },
                    error: error => {
                        nsSnackBar.error( error?.message || __( 'An unexpected error occurred.' ) );
                    }
                });
            event.stopPropagation();
        }
    }
}
</script>