<script lang="ts">
	import { Button } from '@hyvor/design/components';
	import type { SudoStatsDaily } from '../sudoTypes';
	import Section from './Section.svelte';
	import StatsChart from './StatsChart.svelte';

	interface Props {
		daily: SudoStatsDaily[];
	}

	let { daily }: Props = $props();
	let mode: 'volume' | 'rates' = $state('volume');
</script>

<Section title="Trend">
	{#snippet actions()}
		<div class="toggle">
			<Button
				size="x-small"
				variant={mode === 'volume' ? 'fill' : 'outline'}
				onclick={() => (mode = 'volume')}
			>
				Volume
			</Button>
			<Button
				size="x-small"
				variant={mode === 'rates' ? 'fill' : 'outline'}
				onclick={() => (mode = 'rates')}
			>
				Rates
			</Button>
		</div>
	{/snippet}
	<StatsChart data={daily} {mode} />
</Section>

<style>
	.toggle {
		display: flex;
		gap: 5px;
	}
</style>
