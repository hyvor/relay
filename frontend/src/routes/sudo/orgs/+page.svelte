<script lang="ts">
	import { Checkbox, IconMessage, LoadButton, Loader } from '@hyvor/design/components';
	import SingleBox from '../SingleBox.svelte';
	import OrgRow from './OrgRow.svelte';
	import { getOrgs } from '../sudoActions';
	import type { SudoOrg } from '../sudoTypes';

	const PER_PAGE = 50;

	let pausedOnly = $state(false);

	let orgs: SudoOrg[] = $state([]);
	let loading = $state(true);
	let loadingMore = $state(false);
	let hasMore = $state(true);
	let error: string | null = $state(null);

	function load(more = false) {
		if (more) {
			loadingMore = true;
		} else {
			loading = true;
		}

		const beforeId = more && orgs.length > 0 ? orgs[orgs.length - 1].id : null;

		getOrgs(PER_PAGE, beforeId, pausedOnly)
			.then((res) => {
				orgs = more ? [...orgs, ...res] : res;
				hasMore = res.length === PER_PAGE;
				error = null;
			})
			.catch((e) => {
				error = e.message;
			})
			.finally(() => {
				loading = false;
				loadingMore = false;
			});
	}

	// load() reads pausedOnly, so this re-runs (from the first page) when the filter changes.
	$effect(() => {
		load();
	});
</script>

<SingleBox>
	<div class="top">
		<Checkbox bind:checked={pausedOnly}>Sending paused only</Checkbox>
	</div>

	{#if loading}
		<Loader full />
	{:else if error}
		<IconMessage error message={error} />
	{:else if orgs.length === 0}
		<IconMessage empty message="No organizations found" />
	{:else}
		<div class="list">
			<div class="header">
				<div>ID</div>
				<div>Organization</div>
				<div>Projects</div>
				<div>Sending</div>
			</div>

			{#each orgs as org (org.id)}
				<OrgRow {org} />
			{/each}

			<LoadButton
				text="Load More"
				loading={loadingMore}
				show={hasMore}
				on:click={() => load(true)}
			/>
		</div>
	{/if}
</SingleBox>

<style>
	.top {
		display: flex;
		align-items: center;
		padding: 20px 30px;
		border-bottom: 1px solid var(--border);
	}
	.list {
		flex: 1;
		overflow: auto;
		padding: 20px 0;
	}
	.header {
		display: grid;
		grid-template-columns: 0.7fr 3fr 1fr 1fr;
		font-size: 14px;
		font-weight: 600;
		color: var(--text-light);
		gap: 15px;
		padding: 5px 30px 15px;
	}
</style>
