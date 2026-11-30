<script lang="ts">
	import type { SudoStatsTotals } from '../sudoTypes';
	import { compactNum, delta, num, pct } from './statsUtils';
	import Section from './Section.svelte';
	import StatsKpi from './StatsKpi.svelte';

	interface Props {
		totals: SudoStatsTotals;
		previous: SudoStatsTotals;
	}

	let { totals: t, previous: pt }: Props = $props();
</script>

<Section title="Volume">
	<div class="kpis">
		<StatsKpi
			title="Emails submitted"
			value={compactNum(t.send_recipients)}
			delta={delta(t.send_recipients, pt.send_recipients, false)}
			hint="Recipients accepted into the queue (including suppressed ones)"
		/>
		<StatsKpi
			title="Active projects"
			value={num(t.projects)}
			delta={delta(t.projects, pt.projects, false)}
			hint="Projects that submitted at least one email"
		/>
		<StatsKpi
			title="Delivered"
			value={pct(t.rates.accepted, 1)}
			delta={delta(t.rates.accepted, pt.rates.accepted, false)}
			hint="Accepted by the receiving server ÷ submitted"
		/>
		<StatsKpi
			title="Suppressed"
			value={pct(t.rates.suppressed, 1)}
			delta={delta(t.rates.suppressed, pt.rates.suppressed)}
			hint="Recipients skipped because they are on a suppression list"
		/>
	</div>
</Section>

<style>
	.kpis {
		display: flex;
		flex-wrap: wrap;
		margin: -16px -32px -24px;
	}
</style>
