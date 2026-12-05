<script lang="ts">
	import type { SudoStatsProject } from '../sudoTypes';
	import { bounceLevel, complaintLevel, num, pct } from './statsUtils';
	import Section from './Section.svelte';

	interface Props {
		projects: SudoStatsProject[];
		periodText: string;
	}

	let { projects, periodText }: Props = $props();
</script>

<Section title="Projects" subtitle="by volume, {periodText}">
	<div class="table-wrap">
		<table>
			<thead>
				<tr>
					<th>Project</th>
					<th class="r">Submitted</th>
					<th class="r">Delivered</th>
					<th class="r">Bounce</th>
					<th class="r">Complaint</th>
					<th class="r">Suppressed</th>
				</tr>
			</thead>
			<tbody>
				{#each projects as p}
					<tr>
						<td><a href="/sudo/projects/{p.id}">{p.name}</a></td>
						<td class="r">{num(p.send_recipients)}</td>
						<td class="r">{pct(p.rates.accepted, 1)}</td>
						<td class="r {bounceLevel(p.rates.bounce)}">{pct(p.rates.bounce)}</td>
						<td class="r {complaintLevel(p.rates.complaint)}">
							{pct(p.rates.complaint)}
						</td>
						<td class="r">{pct(p.rates.suppressed, 1)}</td>
					</tr>
				{:else}
					<tr><td colspan="6" class="empty">No sends in this period</td></tr>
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
</style>
