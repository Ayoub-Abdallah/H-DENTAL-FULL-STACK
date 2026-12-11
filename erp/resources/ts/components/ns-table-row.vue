<template>
    <tr class="ns-table-row border text-sm" :class="row.$cssClass ? row.$cssClass : ''">
        <td v-if="showCheckboxes" class="font-sans text-center align-middle p-1">
            <ns-checkbox class="inline-block" @change="handleChanged( $event )" :checked="row.$checked"> </ns-checkbox>
        </td>
        <td v-if="prependOptions && showOptions" class="font-sans p-1">
            <div class=""> <!-- flex items-center justify-center -->
                <button @click="toggleMenu( $event )" :class="row.$toggled ? 'active': ''" class="ns-inset-button outline-hidden rounded-full w-24 text-xs m-1 p-1 border"><i class="las la-ellipsis-h"></i> {{ __( 'Options' ) }}</button>
                <div @click="toggleMenu( $event )" v-if="row.$toggled" class="fixed inset-0 z-40"></div>
                <div class="dropdown-holder">
                    <!-- @todo: Move to decoupled component -->
                    <div v-if="row.$toggled" class="zoom-in-entrance anim-duration-300 ns-menu-wrapper z-50 origin-top-left" style="position: fixed; visibility: hidden">
                        <div class="rounded-md">
                            <div role="menu" aria-orientation="vertical" aria-labelledby="options-menu">
                                <template :key="index" v-for="(action,index) of row.$actions">
                                    <a 
                                        :href="action.url" 
                                        :target="(action.type === 'TAB' ? '_blank' : '_self')" 
                                        v-if="[ 'GOTO', 'TAB' ].includes( action.type )" class="ns-action-button block px-4 py-2 text-sm leading-5" role="menuitem" v-html="sanitizeHTML( action.label )"></a>
                                    <a href="javascript:void(0)" @click="triggerAsync( action )" v-if="[ 'GET', 'DELETE', 'POPUP' ].includes( action.type )" class="ns-action-button block px-4 py-2 text-sm leading-5" role="menuitem" v-html="sanitizeHTML( action.label )"></a>
                                </template>
                            </div>
                        </div>
                    </div>
                    <!-- @endtodo -->
                </div>
            </div>
        </td>
        <td :key="identifier" v-for="(column, identifier) of columns" class="font-sans p-1">
            <template v-if="row[ identifier ] && row[ identifier ].type && row[ identifier ].type === 'link'">
                <a target="_blank" :href="row[ identifier ].href" v-html="sanitizeHTML( row[ identifier ].label )"></a>
            </template>
            <template v-if="typeof row[ identifier ] === 'string' || typeof row[ identifier ] === 'number'">
                <template v-if="column.attributes && column.attributes.length > 0">
                    <h3 class="fond-bold text-lg" v-html="sanitizeHTML( row[ identifier ] )"></h3>
                    <div class="flex md:-mx-1 md:flex-wrap flex-col md:flex-row text-xs">
                        <div class="md:px-1 w-full md:w-1/2 lg:w-2/4" v-for="attribute of column.attributes">
                            <strong>{{ attribute.label }}</strong>: {{ row[ attribute.column ] }}
                        </div>
                    </div>
                </template>
                <template v-else>
                    <div v-html="sanitizeHTML( row[ identifier ] )"></div>
                </template>
            </template>
            <template v-if="row[ identifier ] === null">
                <div>{{ __( 'Undefined' ) }}</div>
            </template>
        </td>
        <td v-if="!prependOptions && showOptions" class="font-sans p-1 flex flex-col items-center justify-center">
            <div class=""> <!-- flex items-center justify-center -->
                <button @click="toggleMenu( $event )" :class="row.$toggled ? 'active': ''" class="ns-inset-button outline-hidden rounded-full w-24 text-sm p-1 border"><i class="las la-ellipsis-h"></i> {{ __( 'Options' ) }}</button>
                <div @click="toggleMenu( $event )" v-if="row.$toggled" class="fixed inset-0 z-40"></div>
                <div class="dropdown-holder">
                    <div v-if="row.$toggled" class="zoom-in-entrance anim-duration-300 z-50 origin-top-right w-56 rounded-md shadow-lg ns-menu-wrapper" style="position: fixed; visibility: hidden">
                        <div class="rounded-md">
                            <div role="menu" aria-orientation="vertical" aria-labelledby="options-menu">
                                <template :key="index" v-for="(action,index) of row.$actions">
                                    <a 
                                        :href="action.url" 
                                        :target="(action.type === 'TAB' ? '_blank' : '_self')" 
                                        v-if="[ 'GOTO', 'TAB' ].includes( action.type )" class="ns-action-button block px-4 py-2 text-sm leading-5" role="menuitem" v-html="sanitizeHTML( action.label )"></a>
                                    <a href="javascript:void(0)" @click="triggerAsync( action )" v-if="[ 'GET', 'DELETE', 'POPUP' ].includes( action.type )" class="ns-action-button block px-4 py-2 text-sm leading-5" role="menuitem" v-html="sanitizeHTML( action.label )"></a>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </td>
    </tr>
</template>
<script lang="ts">
import { nsHttpClient, nsSnackBar } from "~/bootstrap";
import { __ } from '~/libraries/lang';
import { sanitizeHTML } from '~/libraries/sanitize';
import NsPosConfirmPopup from "~/popups/ns-pos-confirm-popup.vue";

declare const nsEvent;
declare const Popup;

export default {
    props: [
        'options', 'row', 'columns', 'prependOptions', 'showOptions', 'showCheckboxes'
    ],
    data: () => {
        return {
            optionsToggled: false
        }
    },
    mounted() {
        // ...
    },
    beforeUnmount() {
        this.stopListening();
    },
    methods: {
        __,
        sanitizeHTML,
        getElementOffset(el) {
            const rect = el.getBoundingClientRect();
            
            return {
                top: rect.top + window.pageYOffset,
                left: rect.left + window.pageXOffset,
            };
        },
        /**
         * Opens the row menu next to its button, in screen coordinates: tables scroll horizontally, so a menu
         * positioned inside them was cut off (it appeared, then vanished). Opens upwards near the bottom of
         * the screen and closes when the page scrolls.
         */
        toggleMenu( event?: Event ) {
            this.row.$toggled   =   !this.row.$toggled;
            this.$emit( 'toggled', this.row );

            if ( this.row.$toggled ) {
                const trigger   =   ( event?.currentTarget as HTMLElement | undefined );
                this.$nextTick( () => this.placeMenu( trigger && trigger.classList.contains( 'ns-inset-button' ) ? trigger : undefined ) );
                window.addEventListener( 'scroll', this.closeMenu, true );
                window.addEventListener( 'resize', this.closeMenu );
            } else {
                this.stopListening();
            }
        },
        placeMenu( trigger?: HTMLElement ) {
            const dropdown  =   this.$el.querySelector( '.dropdown-holder > .ns-menu-wrapper' ) as HTMLElement | null;
            const anchor    =   trigger || this.$el.querySelector( '.ns-inset-button' ) as HTMLElement | null;

            if ( ! dropdown || ! anchor ) {
                return;
            }

            const rect      =   anchor.getBoundingClientRect();
            const width     =   dropdown.offsetWidth || 224;
            const height    =   dropdown.offsetHeight || 0;
            const gap       =   6;

            let left        =   this.prependOptions ? rect.left : rect.right - width;
            left            =   Math.max( 8, Math.min( left, window.innerWidth - width - 8 ) );

            let top         =   rect.bottom + gap;

            if ( top + height > window.innerHeight - 8 && rect.top - height - gap > 8 ) {
                top         =   rect.top - height - gap;
            }

            dropdown.style.left         =   left + 'px';
            dropdown.style.top          =   top + 'px';
            dropdown.style.margin       =   '0';
            dropdown.style.visibility   =   'visible';
        },
        closeMenu() {
            if ( this.row.$toggled ) {
                this.row.$toggled   =   false;
                this.$emit( 'toggled', this.row );
            }

            this.stopListening();
        },
        stopListening() {
            window.removeEventListener( 'scroll', this.closeMenu, true );
            window.removeEventListener( 'resize', this.closeMenu );
        },
        handleChanged( event ) {
            this.row.$checked   =   event;
            this.$emit( 'updated', this.row );
        },
        triggerAsync( action ) {
            if ( action.confirm !== null ) {
                Popup.show( NsPosConfirmPopup, {
                    title: action.confirm.title || __( 'Confirm Your Action' ),
                    message: action.confirm.message || __( 'Would you like to delete this entry?' ),
                    onAction: ( confirm ) => {
                        if ( confirm ) {
                            nsHttpClient[ action.type.toLowerCase() ]( action.url )
                                .subscribe( response => {
                                    nsSnackBar.success( response.message );
                                    this.$emit( 'reload', this.row );
                                }, ( response ) => {
                                    this.toggleMenu();
                                    nsSnackBar.error( response.message );
                                })
                        }
                    }
                });
            } else {
                /**
                 * why using nsEvent instead of nsHooks ?
                 */
                nsEvent.emit({
                    identifier: 'ns-table-row-action',
                    value: { action, row: this.row, component : this }
                });
                this.toggleMenu();
            }
        },

        /**
         * Will catch custom popup opening that define a component.
         * @param action an object that defined the action
         * @param row the object that has the actual row
         * @returns {mixed}
         */
        triggerPopup( action, row ) {
            const component     =   (window).nsExtraComponents[ action.component ];

            /**
             * it might be relaying on manual popups.
             */
            if ( action.component ) {
                if ( component ) {
                    return new Promise( ( resolve, reject ) => {
                        Popup.show( component, { resolve, reject, row, action });
                    });
                } else {
                    return nsSnackBar.error( __( `Unable to load the component "${action.component}". Make sure the component is registered to "nsExtraComponents".` ) );
                }
            } else {
                this.triggerAsync( action );
            }
        }
    },
}
</script>