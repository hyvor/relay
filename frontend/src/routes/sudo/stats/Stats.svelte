<script lang="ts">
	import { onMount } from 'svelte';
	import { getSudoStats } from '../sudoActions';
	import type { SudoStats } from '../sudoTypes';
	import { IconMessage, Loader, TabNav, TabNavItem } from '@hyvor/design/components';
	import { isoDate, periodLabel, prevLabel, type Period } from './statsUtils';
	import StatsPeriodSelector from './StatsPeriodSelector.svelte';
	import StatsOverview from './StatsOverview.svelte';
	import StatsIps from './StatsIps.svelte';
	import StatsProjects from './StatsProjects.svelte';

	let stats: SudoStats | null = $state(null);
	let loading = $state(true);
	let error = $state('');
	let period: Period = $state('7d');
	let customFrom = $state(isoDate(new Date(Date.now() - 13 * 86400000)));
	let customTo = $state(isoDate(new Date()));
	let tab: 'overview' | 'ips' | 'projects' = $state('overview');

	onMount(load);

	function load() {
		loading = true;
		error = '';
		getSudoStats(period, customFrom, customTo)
			.then((res) => (stats = res))
			.catch((e) => (error = e.message || 'Failed to load stats'))
			.finally(() => (loading = false));
	}

	function setPeriod(p: Period) {
		period = p;
		if (p !== 'custom') load();
	}
</script>

<div class="page">
	<div class="header">
		<div>
			<h2>Stats</h2>
			{#if stats}
				<div class="sub">
					{stats.start_date === stats.end_date
						? stats.start_date
						: `${stats.start_date} → ${stats.end_date}`} · compared with {prevLabel(
						period
					)} · all dates are in UTC
				</div>
			{/if}
		</div>
		<StatsPeriodSelector
			{period}
			bind:customFrom
			bind:customTo
			onPeriodChange={setPeriod}
			onApplyCustom={load}
		/>
	</div>

	<div class="tabs">
		<TabNav>
			<TabNavItem
				name="overview"
				active={tab === 'overview'}
				onclick={() => (tab = 'overview')}
			>
				Overview
			</TabNavItem>
			<TabNavItem name="ips" active={tab === 'ips'} onclick={() => (tab = 'ips')}>
				IP Addresses
			</TabNavItem>
			<TabNavItem
				name="projects"
				active={tab === 'projects'}
				onclick={() => (tab = 'projects')}
			>
				Projects
			</TabNavItem>
		</TabNav>
	</div>

	{#if loading && !stats}
		<Loader block padding={55} />
	{:else if error}
		<IconMessage error message={error} />
	{:else if stats}
		<div class="content" class:loading>
			{#if tab === 'overview'}
				<StatsOverview {stats} {period} />
			{:else if tab === 'ips'}
				<StatsIps
					ips={stats.ips}
					periodText={periodLabel(period, stats.start_date, stats.end_date)}
				/>
			{:else if tab === 'projects'}
				<StatsProjects
					projects={stats.projects}
					periodText={periodLabel(period, stats.start_date, stats.end_date)}
				/>
			{/if}
		</div>
	{/if}
</div>

<style>
	.page {
		display: flex;
		flex-direction: column;
		flex: 1;
		min-height: 0;
		overflow: auto;
	}
	.header {
		display: flex;
		justify-content: space-between;
		align-items: flex-start;
		padding: 24px 40px 12px;
	}
	h2 {
		margin: 0;
		font-size: 22px;
	}
	.sub {
		color: var(--text-light);
		font-size: 13px;
	}
	.tabs {
		padding: 0 30px;
	}
	.content.loading {
		opacity: 0.5;
	}
</style>
