<script lang="ts">
	import { onMount } from 'svelte';
	import { getAppConfig } from '../../lib/stores/consoleStore';

	/**
	 * Collects a payment method using the HYVOR Core card-component-iframe.
	 * It is a card, or a SEPA Direct Debit for organizations that have it enabled in Core.
	 */

	export interface CollectedCard {
		stripe_payment_method_id: string;
		brand: string;
		last4: string;
		exp_month: number;
		exp_year: number;
	}

	export interface CollectedSepaDebit {
		stripe_payment_method_id: string;
		last4: string;
		country: string | null;
		bank_code: string | null;
	}

	export interface CollectedPaymentMethod {
		stripe_payment_method_id: string;
		type: 'card' | 'sepa_debit';
		card: CollectedCard | null;
		sepa_debit: CollectedSepaDebit | null;
	}

	interface Props {
		onSuccess: (paymentMethod: CollectedPaymentMethod) => void;
		onError: (message: string) => void;
		paymentMethodAdded: boolean;
	}

	let { onSuccess, onError, paymentMethodAdded = $bindable() }: Props = $props();

	let wrap: HTMLDivElement | undefined = $state(undefined);

	/**
	 * Core sends `payment_method` (card or SEPA Direct Debit).
	 * Older Core versions only send `card` (null for SEPA Direct Debit), so it is used as a fallback.
	 */
	function getPaymentMethod(event: Event): CollectedPaymentMethod | undefined {
		const detail = (event as CustomEvent).detail;

		const paymentMethod = detail?.payment_method as CollectedPaymentMethod | undefined;
		if (paymentMethod) {
			return paymentMethod;
		}

		const card = detail?.card as CollectedCard | undefined;
		if (card) {
			return {
				stripe_payment_method_id: card.stripe_payment_method_id,
				type: 'card',
				card,
				sepa_debit: null
			};
		}

		return undefined;
	}

	onMount(() => {
		if (!wrap) {
			return;
		}

		const script = document.createElement('script');
		script.src = getAppConfig().hyvor.instance + '/js/card-component-iframe.js';
		// eslint-disable-next-line svelte/no-dom-manipulating -- loading a third-party embed script
		wrap.appendChild(script);

		function handleSuccess(event: Event) {
			const paymentMethod = getPaymentMethod(event);
			if (paymentMethod) {
				paymentMethodAdded = true;
				onSuccess(paymentMethod);
			}
		}

		function handleError(event: Event) {
			const message = (event as CustomEvent).detail?.message as string | undefined;
			onError(message || 'Failed to add payment method. Please try again.');
		}

		function handleExisting(event: Event) {
			if (getPaymentMethod(event)) {
				paymentMethodAdded = true;
			}
		}

		window.addEventListener('card-component-iframe-success', handleSuccess);
		window.addEventListener('card-component-iframe-error', handleError);
		window.addEventListener('card-component-iframe-existing', handleExisting);

		return () => {
			window.removeEventListener('card-component-iframe-success', handleSuccess);
			window.removeEventListener('card-component-iframe-error', handleError);
			window.removeEventListener('card-component-iframe-existing', handleExisting);
			// eslint-disable-next-line svelte/no-dom-manipulating -- undo the appendChild above
			wrap?.removeChild(script);
		};
	});
</script>

<div class="payment-method-collector" bind:this={wrap}></div>

<style>
	.payment-method-collector {
		min-height: 250px;
	}
</style>
