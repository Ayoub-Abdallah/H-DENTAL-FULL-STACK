import { defineAsyncComponent } from 'vue/dist/vue.esm-bundler';
import hdGlobalSearch from './hd-global-search.vue';

/**
 * H Dental Products — dashboard components (registered globally on the
 * dashboard content app; the header search is used by the header app).
 */
const pages = import.meta.glob( './hd-*.vue' );

const components: Record<string, any> = {
    hdGlobalSearch,
};

for ( const path in pages ) {
    const name = path.replace( './', '' ).replace( '.vue', '' );

    if ( name === 'hd-global-search' ) {
        continue;
    }

    const camel = name.replace( /-([a-z])/g, ( _, letter ) => letter.toUpperCase() );
    components[ camel ] = defineAsyncComponent( pages[ path ] as any );
}

export default components;
