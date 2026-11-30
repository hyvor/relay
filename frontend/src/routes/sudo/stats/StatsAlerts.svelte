<script lang="ts">
	import { Callout } from '@hyvor/design/components';
	import type { SudoStats } from '../sudoTypes';
	import {
		bounceLevel,
		complaintLevel,
		deferLevel,
		infraLevel,
		pct,
		periodLabel,
		thresholds,
		type Level,
		type Period
	} from './statsUtils';
	import Section from './Section.svelte';

	interface Props {
		stats: SudoStats;
		period: Period;
	}

	let { stats, period }: Props = $props();

	interface Alert {
		level: Exclude<Level, 'ok'>;
		text: string;
	}

	const alerts: Alert[] = $derived.by(() => {
		const out: Alert[] = [];
		const t = stats.totals;
		const minVolume = thresholds().min_volume_for_alerts;

		const complaint = complaintLevel(t.rates.complaint);
		if (complaint !== 'ok') {
			out.push({
				level: complaint,
				text: `Overall complaint rate is ${pct(t.rates.complaint)} (Gmail/Yahoo require < 0.30%, aim for < 0.10%).`
			});
		}
		const bounce = bounceLevel(t.rates.bounce);
		if (bounce !== 'ok') {
			out.push({ level: bounce, text: `Overall bounce rate is ${pct(t.rates.bounce)}.` });
		}
		const infra = infraLevel(t.rates.bounce_infrastructure);
		if (infra !== 'ok') {
			out.push({
				level: infra,
				text: `Infrastructure bounces are ${pct(t.rates.bounce_infrastructure)} of attempts. This is on us (blocklists, bad PTR, throttling), not senders.`
			});
		}
		for (const ip of stats.ips) {
			if (ip.attempted < minVolume) continue;
			if (
				infraLevel(ip.rates.bounce_infrastructure) !== 'ok' ||
				deferLevel(ip.rates.deferred) !== 'ok'
			) {
				out.push({
					level: 'bad',
					text: `IP ${ip.ip} (${ip.server}) looks unhealthy: ${pct(ip.rates.bounce_infrastructure)} infra bounces, ${pct(ip.rates.deferred, 1)} deferred.`
				});
			}
			if (!ip.ptr_valid) {
				out.push({ level: 'warn', text: `IP ${ip.ip} (${ip.server}) has invalid PTR records.` });
			}
		}
		for (const p of stats.projects) {
			if (p.send_recipients < minVolume) continue;
			if (complaintLevel(p.rates.complaint) === 'bad') {
				out.push({
					level: 'bad',
					text: `Project "${p.name}" has a ${pct(p.rates.complaint)} complaint rate.`
				});
			} else if (bounceLevel(p.rates.bounce) === 'bad') {
				out.push({
					level: 'warn',
					text: `Project "${p.name}" has a ${pct(p.rates.bounce)} bounce rate.`
				});
			}
		}
		return out.sort((a, b) => (a.level === b.level ? 0 : a.level === 'bad' ? -1 : 1));
	});
</script>

<Section title="Alerts">
	<div class="alerts">
		{#if alerts.length === 0}
			<Callout type="success">
				Everything looks healthy for {periodLabel(period, stats.start_date, stats.end_date)}.
			</Callout>
		{:else}
			{#each alerts as a}
				<Callout type={a.level === 'bad' ? 'danger' : 'warning'}>{a.text}</Callout>
			{/each}
		{/if}
	</div>
</Section>

<style>
	.alerts {
		display: flex;
		flex-direction: column;
		gap: 8px;
	}
</style>
