<script lang="ts">
	import { Button } from '@hyvor/design/components';
	import { isoDate, type Period } from './statsUtils';

	interface Props {
		period: Period;
		customFrom: string;
		customTo: string;
		onPeriodChange: (p: Period) => void;
		onApplyCustom: () => void;
	}

	let {
		period,
		customFrom = $bindable(),
		customTo = $bindable(),
		onPeriodChange,
		onApplyCustom
	}: Props = $props();

	const todayIso = isoDate(new Date());

	const periods: [Period, string][] = [
		['today', 'Today'],
		['7d', '7d'],
		['30d', '30d'],
		['1y', '1y'],
		['custom', 'Custom']
	];

	const customValid = $derived(
		!!customFrom &&
			!!customTo &&
			customFrom <= customTo &&
			(new Date(customTo).getTime() - new Date(customFrom).getTime()) / 86400000 < 366
	);
</script>

<div class="wrap">
	<div class="buttons">
		{#each periods as [p, label]}
			<Button
				size="x-small"
				variant={period === p ? 'fill' : 'outline'}
				onclick={() => onPeriodChange(p)}
			>
				{label}
			</Button>
		{/each}
	</div>
	{#if period === 'custom'}
		<form
			class="custom-range"
			onsubmit={(e) => {
				e.preventDefault();
				if (customValid) onApplyCustom();
			}}
		>
			<input type="date" bind:value={customFrom} max={customTo || todayIso} />
			<span>→</span>
			<input type="date" bind:value={customTo} min={customFrom} max={todayIso} />
			<Button size="x-small" type="submit" disabled={!customValid}>Apply</Button>
		</form>
		{#if !customValid}
			<div class="hint">Pick a valid range (max 366 days)</div>
		{:else}
			<div class="note">Dates are in UTC</div>
		{/if}
	{/if}
</div>

<style>
	.wrap {
		display: flex;
		flex-direction: column;
		align-items: flex-end;
		gap: 8px;
	}
	.buttons {
		display: flex;
		gap: 5px;
	}
	.custom-range {
		display: flex;
		align-items: center;
		gap: 6px;
	}
	.custom-range input {
		background: var(--input);
		border: 1px solid var(--border);
		border-radius: 20px;
		padding: 3px 10px;
		font-size: 13px;
		color: var(--text);
		font-family: inherit;
	}
	.note {
		font-size: 12px;
		color: var(--text-light);
	}
	.hint {
		font-size: 12px;
		color: var(--red);
	}
</style>
