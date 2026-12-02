<script lang="ts">
	import type { SudoStatsTotals } from '../sudoTypes';
	import { funnel, infraLevel, num, pct } from './statsUtils';
	import Section from './Section.svelte';

	interface Props {
		totals: SudoStatsTotals;
		periodText: string;
	}

	let { totals: t, periodText }: Props = $props();
</script>

<Section title="Delivery funnel" subtitle={periodText}>
	<div class="funnel">
		{#each funnel(t) as f}
			<div class="row">
				<div>{f.label}</div>
				<div class="bar-wrap">
					<div class="bar {f.cls}" style="width: {f.width}%"></div>
				</div>
				<div class="value">{num(f.value)}</div>
			</div>
		{/each}
	</div>
	<div class="bounce-split">
		Bounces:
		<span>recipient <b>{num(t.bounced_recipient)}</b> ({pct(t.rates.bounce_recipient)})</span>
		<span class={infraLevel(t.rates.bounce_infrastructure)}>
			infrastructure <b>{num(t.bounced_infrastructure)}</b> ({pct(
				t.rates.bounce_infrastructure
			)})
		</span>
		<span>unknown <b>{num(t.bounced_unknown)}</b> ({pct(t.rates.bounce_unknown)})</span>
	</div>
</Section>

<style>
	.funnel {
		display: flex;
		flex-direction: column;
		gap: 6px;
	}
	.row {
		display: grid;
		grid-template-columns: 90px 1fr 90px;
		align-items: center;
		gap: 10px;
		font-size: 13px;
	}
	.bar-wrap {
		background: var(--hover, #f4f4f4);
		height: 14px;
		overflow: hidden;
		border-radius: 4px;
	}
	.bar {
		height: 100%;
		border-radius: 4px;
	}
	.value {
		text-align: right;
		font-variant-numeric: tabular-nums;
	}
	.f-grey {
		background: #b5b5b5;
	}
	.f-green {
		background: #7fb77f;
	}
	.f-red {
		background: #e06666;
	}
	.f-orange {
		background: #e0a23b;
	}
	.f-blue {
		background: #6b9bd1;
	}
	.f-purple {
		background: #9b6bd1;
	}
	.bounce-split {
		margin-top: 14px;
		font-size: 13px;
		color: var(--text-light);
		display: flex;
		gap: 18px;
		flex-wrap: wrap;
	}
	.warn {
		color: var(--orange);
	}
	.bad {
		color: var(--red);
	}
</style>
