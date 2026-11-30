<script lang="ts">
	import type { SudoStatsTotals } from '../sudoTypes';
	import { bounceLevel, complaintLevel, deferLevel, delta, infraLevel, pct } from './statsUtils';
	import Section from './Section.svelte';
	import StatsKpi from './StatsKpi.svelte';

	interface Props {
		totals: SudoStatsTotals;
		previous: SudoStatsTotals;
	}

	let { totals: t, previous: pt }: Props = $props();
</script>

<Section title="Reputation">
	<div class="kpis">
		<StatsKpi
			title="Bounce rate"
			value={pct(t.rates.bounce)}
			level={bounceLevel(t.rates.bounce)}
			delta={delta(t.rates.bounce, pt.rates.bounce)}
			hint="All bounces ÷ submitted. < 5% fine, ≥ 5% warning, ≥ 10% critical"
		/>
		<StatsKpi
			title="Complaint rate"
			value={pct(t.rates.complaint)}
			level={complaintLevel(t.rates.complaint)}
			delta={delta(t.rates.complaint, pt.rates.complaint)}
			hint="Spam complaints ÷ (accepted + complained). Keep < 0.10%; Gmail/Yahoo enforce 0.30%"
		/>
		<StatsKpi
			title="Infra bounces"
			value={pct(t.rates.bounce_infrastructure)}
			level={infraLevel(t.rates.bounce_infrastructure)}
			delta={delta(t.rates.bounce_infrastructure, pt.rates.bounce_infrastructure)}
			hint="Bounces caused by our infrastructure (blocklists, PTR, throttling). Should be ~0%"
		/>
		<StatsKpi
			title="Deferred"
			value={pct(t.rates.deferred, 1)}
			level={deferLevel(t.rates.deferred)}
			delta={delta(t.rates.deferred, pt.rates.deferred)}
			hint="Recipients still being retried (receivers throttling us)"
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
