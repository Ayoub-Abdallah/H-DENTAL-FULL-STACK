<template>
    <div class="flex flex-col mb-2 flex-auto ns-input" :class="hasError ? 'has-error' : 'is-pristine'">
        <label v-if="field.label && ( field.label.length > 0)" :for="field.name" class="block leading-5 font-medium"><slot></slot></label>
        <div :class="( field.description || field.errors > 0 ? 'mb-2' : ''  )" class="mt-1 relative overflow-hidden border rounded-md focus:shadow-sm">
            <div v-if="leading" class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <span class="leading sm:text-sm sm:leading-5">
                {{ leading }}
                </span>
            </div>
            <div v-if="field.prefix" class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <span class="prefix sm:text-sm sm:leading-5">
                {{ field.prefix }}
                </span>
            </div>
            <input
                :name="field.name"
                :disabled="field.disabled"
                v-model="field.value"
                :id="field.name" :type="inputType"
                :autocomplete="isPassword ? ( field.name === 'password' && ! field.confirm ? 'current-password' : 'new-password' ) : undefined"
                :class="[ inputClass, isPassword ? 'pr-11' : '' ]" class="block w-full sm:text-sm sm:leading-5 h-10" :placeholder="field.placeholder || ''" />
            <button v-if="isPassword" type="button" class="ns-password-eye absolute inset-y-0 right-0 px-3 flex items-center"
                :aria-label="revealed ? __( 'Hide password' ) : __( 'Show password' )"
                :title="revealed ? __( 'Hide password' ) : __( 'Show password' )"
                :aria-pressed="revealed"
                @click="revealed = ! revealed">
                <i class="las text-xl" :class="revealed ? 'la-eye-slash' : 'la-eye'"></i>
            </button>
            <div v-else-if="field.suffix" class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                <span class="suffix sm:text-sm sm:leading-5">
                {{ field.suffix }}
                </span>
            </div>
        </div>
        <ns-field-description :field="field"></ns-field-description>
    </div>
</template>
<script>
import { __ } from '~/libraries/lang';

export default {
    data: () => {
        return {
            revealed: false,
        }
    },
    mounted() {
        // ...
    },
    computed: {
        hasError() {
            if ( this.field.errors !== undefined && this.field.errors.length > 0 ) {
                return true;
            }
            return false;
        },
        /**
         * Password fields get an eye button to show what was typed.
         */
        isPassword() {
            return ( this.type || this.field.type ) === 'password';
        },
        inputType() {
            if ( this.isPassword ) {
                return this.revealed ? 'text' : 'password';
            }

            return this.type || this.field.type || 'text';
        },
        disabledClass() {
            return this.field.disabled ? 'ns-disabled cursor-not-allowed' : '';
        },
        inputClass() {
            return this.disabledClass + ' ' + this.leadClass
        },
        leadClass() {
            return this.leading ? 'pl-8' : 'px-4';
        }
    },
    methods: {
        __,
    },
    props: [ 'placeholder', 'leading', 'type', 'field' ],
}
</script>
