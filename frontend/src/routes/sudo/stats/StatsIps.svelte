<script lang="ts">
	import type { SudoStatsIp } from '../sudoTypes';
	import { bounceLevel, deferLevel, infraLevel, num, pct } from './statsUtils';
	import Section from './Section.svelte';

	interface Props {
		ips: SudoStatsIp[];
		periodText: string;
	}

	let { ips, periodText }: Props = $props();
</script>

<Section title="IP addresses" subtitle={periodText}>
	<div class="table-wrap">
		<table>
			<thead>
				<tr>
					<th>IP</th>
					<th>Server</th>
					<th class="r">Attempted</th>
					<th class="r">Delivered</th>
					<th class="r">Deferred</th>
					<th class="r">Bounce</th>
					<th class="r">Infra</th>
					<th>PTR</th>
				</tr>
			</thead>
			<tbody>
				{#each ips as ip}
					<tr>
						<td>{ip.ip}</td>
						<td>{ip.server}</td>
						<td class="r">{num(ip.attempted)}</td>
						<td class="r">{pct(ip.rates.accepted, 1)}</td>
						<td class="r {deferLevel(ip.rates.deferred)}">{pct(ip.rates.deferred, 1)}</td>
						<td class="r {bounceLevel(ip.rates.bounce)}">{pct(ip.rates.bounce)}</td>
						<td class="r {infraLevel(ip.rates.bounce_infrastructure)}">
							{pct(ip.rates.bounce_infrastructure)}
						</td>
						<td class={ip.ptr_valid ? 'good' : 'bad'}>{ip.ptr_valid ? 'valid' : 'invalid'}</td>
					</tr>
				{:else}
					<tr><td colspan="8" class="empty">No IP addresses</td></tr>
				{/each}
			</tbody>
		</table>
	</div>
</Section>

<style>
	.table-wrap {
		overflow-x: auto;
	}
	table {
		width: 100%;
		border-collapse: collapse;
		font-size: 14px;
	}
	th {
		text-align: left;
		font-weight: 500;
		font-size: 12px;
		color: var(--text-light);
		padding: 4px 8px;
		border-bottom: 1px solid var(--border);
		white-space: nowrap;
	}
	td {
		padding: 8px;
	}
	tr:not(:last-child) td {
		border-bottom: 1px solid var(--border);
	}
	.r {
		text-align: right;
		font-variant-numeric: tabular-nums;
	}
	.empty {
		text-align: center;
		color: var(--text-light);
		padding: 20px;
	}
	.warn {
		color: var(--orange);
	}
	.bad {
		color: var(--red);
	}
	.good {
		color: var(--green);
	}
</style>
