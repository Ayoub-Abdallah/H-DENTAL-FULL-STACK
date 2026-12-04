<template>
    <svg :viewBox="`0 0 ${width} ${height}`" preserveAspectRatio="none" class="w-full h-full" aria-hidden="true">
        <defs>
            <linearGradient :id="gradientId" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" :stop-color="color" stop-opacity="0.28" />
                <stop offset="100%" :stop-color="color" stop-opacity="0" />
            </linearGradient>
        </defs>
        <path :d="areaPath" :fill="`url(#${gradientId})`" />
        <path :d="linePath" fill="none" :stroke="color" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" />
        <circle v-if="dot" :cx="dot.x" :cy="dot.y" r="3.6" fill="#fff" :stroke="color" stroke-width="2.2" />
    </svg>
</template>
<script lang="ts">
let uid = 0;

export default {
    name: 'hd-sparkline',
    props: {
        values: { type: Array, default: () => [] },
        color: { type: String, default: '#0b6bff' },
    },
    data() {
        return { width: 220, height: 72, gradientId: `hd-spark-${++uid}` };
    },
    computed: {
        points() {
            let values = ( this.values as number[] ).map( Number );

            if ( values.length < 2 ) {
                values = [ 0, 0 ];
            }

            const max = Math.max( ...values );
            const min = Math.min( ...values );
            const span = max - min || 1;
            const stepX = this.width / ( values.length - 1 );

            return values.map( ( value, index ) => ({
                x: index * stepX,
                y: this.height - 8 - ( ( value - min ) / span ) * ( this.height - 22 ),
            }) );
        },
        linePath() {
            const points = this.points;
            if ( points.length === 0 ) {
                return '';
            }
            let path = `M ${points[ 0 ].x} ${points[ 0 ].y}`;
            for ( let i = 0; i < points.length - 1; i++ ) {
                const p0 = points[ i - 1 ] || points[ i ];
                const p1 = points[ i ];
                const p2 = points[ i + 1 ];
                const p3 = points[ i + 2 ] || p2;
                const cp1x = p1.x + ( p2.x - p0.x ) / 6;
                const cp1y = p1.y + ( p2.y - p0.y ) / 6;
                const cp2x = p2.x - ( p3.x - p1.x ) / 6;
                const cp2y = p2.y - ( p3.y - p1.y ) / 6;
                path += ` C ${cp1x} ${cp1y}, ${cp2x} ${cp2y}, ${p2.x} ${p2.y}`;
            }
            return path;
        },
        areaPath() {
            const points = this.points;
            if ( points.length === 0 ) {
                return '';
            }
            return `${this.linePath} L ${points[ points.length - 1 ].x} ${this.height} L ${points[ 0 ].x} ${this.height} Z`;
        },
        dot() {
            const points = this.points;
            return points.length > 2 ? points[ points.length - 3 ] : null;
        },
    },
};
</script>
