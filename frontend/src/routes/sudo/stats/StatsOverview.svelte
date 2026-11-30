<script lang="ts">
	import type { SudoStats } from '../sudoTypes';
	import { periodLabel, type Period } from './statsUtils';
	import StatsAlerts from './StatsAlerts.svelte';
	import StatsVolume from './StatsVolume.svelte';
	import StatsReputation from './StatsReputation.svelte';
	import StatsTrend from './StatsTrend.svelte';
	import StatsFunnel from './StatsFunnel.svelte';

	interface Props {
		stats: SudoStats;
		period: Period;
	}

	let { stats, period }: Props = $props();
</script>

<StatsAlerts {stats} {period} />
<StatsVolume totals={stats.totals} previous={stats.previous_totals} />
<StatsReputation totals={stats.totals} previous={stats.previous_totals} />
<StatsTrend daily={stats.daily} />
<StatsFunnel
	totals={stats.totals}
	periodText={periodLabel(period, stats.start_date, stats.end_date)}
/>
