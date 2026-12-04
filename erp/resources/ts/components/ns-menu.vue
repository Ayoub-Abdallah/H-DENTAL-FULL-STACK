<template>
    <li class="ns-aside-menu-item" :class="{ 'has-children': hasChildren, 'is-open': open, 'is-active': active }">
        <a v-if="to && ! hasChildren" @click="goTo( to, $event )" :href="to" :class="itemClass" class="ns-aside-menu" :aria-label="label">
            <i class="ns-aside-menu-icon" :class="iconClass" aria-hidden="true"></i>
            <span class="ns-aside-menu-label">{{ label }}</span>
            <span v-if="notification > 0" class="notification-label">{{ notification }}</span>
        </a>
        <a v-else @click="onParentClick( $event )" :href="href || '#'" :class="itemClass" class="ns-aside-menu" :aria-label="label" :aria-expanded="hasChildren ? ( open ? 'true' : 'false' ) : undefined">
            <i class="ns-aside-menu-icon" :class="iconClass" aria-hidden="true"></i>
            <span class="ns-aside-menu-label">{{ label }}</span>
            <span v-if="notification > 0" class="notification-label">{{ notification }}</span>
            <i v-else-if="hasChildren && ! href" class="ns-aside-menu-chevron las la-angle-down" aria-hidden="true"></i>
        </a>
        <ul :class="open ? 'is-open' : 'hidden'" class="submenu-wrapper">
            <li class="hd-flyout-title" aria-hidden="true">{{ label }}</li>
            <slot></slot>
        </ul>
    </li>
</template>
<script lang="ts">
declare const nsEvent;

export default {
    data: () => {
        return {
            open : false,
            active: false,
            hasChildren: false
        }
    },
    props: [ 'href', 'to', 'label', 'icon', 'notification', 'toggled', 'identifier' ],
    computed: {
        iconClass() {
            if ( !this.icon || this.icon.length === 0 ) {
                return 'las la-star';
            }
            if ( this.icon.includes( 'las' ) || this.icon.includes( 'lab' ) ) {
                return this.icon;
            }
            return 'las ' + this.icon;
        },
        itemClass() {
            if ( this.active ) {
                return 'toggled';
            }

            return this.open ? 'open normal' : 'normal';
        },
    },
    mounted() {
        this.hasChildren    =   this.$el.querySelectorAll( '.submenu' ).length > 0;

        /**
         * "toggled" is sent by the server for the section of the current page:
         * it is both highlighted and expanded.
         */
        const isCurrentSection  =   this.toggled === true || this.toggled === 'true' || this.toggled === '1' || this.toggled === 1;
        this.active     =   isCurrentSection;
        this.open       =   isCurrentSection;

        nsEvent.subject().subscribe( event => {
            if ( event.identifier === 'side-menu.open' && event.value !== this.identifier ) {
                this.open    =   false;
            }
        });
    },
    methods: {
        onParentClick( event: MouseEvent ) {
            if ( this.href && this.href.length > 0 && ! this.hasChildren ) {
                return;
            }

            event.preventDefault();

            /**
             * On the collapsed rail the submenu is shown as a flyout on hover:
             * a click goes straight to the first entry of the section.
             */
            const shell = ( window as any ).hdShell;
            if ( shell && shell.isCollapsed() ) {
                const first = this.$el.querySelector( '.submenu a[href]' ) as HTMLAnchorElement | null;
                if ( first ) {
                    window.location.href = first.href;
                }
                return;
            }

            this.open   =   ! this.open;

            if ( this.open ) {
                nsEvent.emit({
                    identifier: 'side-menu.open',
                    value: this.identifier
                });
            }
        },
        goTo( url, event ) {
            this.$router.push( url );
            event.preventDefault();
            return false;
        },
    }
}
</script>
