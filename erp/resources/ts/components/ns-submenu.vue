<script>
export default {
    props: [ 'href', 'label', 'active', 'to' ],
    methods: {
        goTo( url, event ) {
            this.$router.push( url );
            event.preventDefault();
            return false;
        },
    }
}
</script>
<template>
    <li class="submenu">
        <a v-if="href" :class="active ? 'active' : 'normal'" :href="href" :aria-current="active ? 'page' : undefined" class="ns-aside-submenu">
            <slot></slot>
        </a>
        <a v-else-if="to" :class="active ? 'active' : 'normal'" @click="goTo( to, $event )" :href="to" class="ns-aside-submenu">
            <slot></slot>
        </a>
    </li>
</template>
