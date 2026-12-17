<script lang="ts">
	import { page } from '$app/state';
	import { Button, CodeBlock, IconMessage, Loader } from '@hyvor/design/components';
	import IconCaretLeft from '@hyvor/icons/IconCaretLeft';
	import { onMount } from 'svelte';
	import SingleBox from '../../SingleBox.svelte';
	import SendPauseControl from '../../SendPauseControl.svelte';
	import ProjectRow from '../../projects/ProjectRow.svelte';
	import { getOrg } from '../../sudoActions';
	import { flagByCountryCode } from '#lib/helpers/countryCode.ts';
	import type { SudoOrg, SudoProject } from '../../sudoTypes';
	import { sudoConfigStore } from '../../sudoStore';

	let org: SudoOrg | null = $state(null);
	let projects: SudoProject[] = $state([]);
	let loading = $state(true);
	let error: string | null = $state(null);

	onMount(() => {
		getOrg(Number(page.params.id))
			.then((result) => {
				org = result.org;
				projects = result.projects;
			})
			.catch((err) => {
				error = err?.message ?? 'Failed to load organization';
			})
			.finally(() => {
				loading = false;
			});
	});
</script>

<SingleBox>
	{#if loading}
		<Loader full />
	{:else if error}
		<IconMessage error message={error} />
	{:else if org}
		<div class="header">
			<Button size="small" color="input" as="a" href="/sudo/orgs">
				{#snippet start()}
					<IconCaretLeft size={12} />
				{/snippet}
				All Organizations
			</Button>
			<div class="title">
				{org.org?.name ?? 'Unknown organization'}
				<span class="muted">#{org.id}</span>
			</div>
		</div>

		<div class="content">
			<div class="fields">
				<div class="field">
					<div class="label">Organization</div>
					<div class="value">
						{#if org.org}
							<div class="org-name">
								{org.org.name}
								{#if org.org.billing_address?.country}
									<span title={org.org.billing_address.country}>
										{flagByCountryCode(org.org.billing_address.country)}
									</span>
								{/if}
							</div>
							{#if org.org.billing_email}
								<div class="muted">{org.org.billing_email}</div>
							{/if}
							{#if $sudoConfigStore.deployment === 'cloud'}
								<div class="org-link">
									<Button
										as="a"
										href="https://hyvor.com/sudo/core/organizations/{org.id}"
										size="x-small"
										target="_blank"
										color="input"
									>
										Core &rarr;
									</Button>
								</div>
							{/if}
						{:else}
							<span class="muted">Could not be resolved</span>
						{/if}
					</div>
				</div>
				<div class="field">
					<div class="label">Projects</div>
					<div class="value">{org.projects_count}</div>
				</div>
				<div class="field">
					<div class="label">Sending</div>
					<div class="value">
						<SendPauseControl
							type="org"
							id={org.id}
							bind:pausedAt={org.send_paused_at}
						/>
					</div>
				</div>
			</div>

			<div class="section-title">Projects</div>
			{#if projects.length === 0}
				<IconMessage empty message="This organization has no projects" />
			{:else}
				<div class="projects">
					{#each projects as project (project.id)}
						<ProjectRow {project} org={org.org} />
					{/each}
				</div>
			{/if}

			<div class="dump">
				<div class="section-title">Object dump</div>
				<CodeBlock code={JSON.stringify(org, null, 4)} language="json" />
			</div>
		</div>
	{/if}
</SingleBox>

<style>
	.header {
		display: flex;
		align-items: center;
		gap: 15px;
		padding: 15px 25px;
		border-bottom: 1px solid var(--border);
	}
	.title {
		font-size: 14px;
		font-weight: 600;
	}
	.muted {
		color: var(--text-light);
		font-weight: normal;
		margin-left: 4px;
	}
	.content {
		flex: 1;
		overflow: auto;
		padding: 25px;
	}
	.fields {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
		gap: 20px;
		margin-bottom: 30px;
	}
	.field .label {
		font-size: 12px;
		color: var(--text-light);
		margin-bottom: 4px;
	}
	.field .value {
		font-size: 14px;
		word-break: break-word;
	}
	.org-name {
		font-weight: 600;
	}
	.org-link {
		margin-top: 4px;
	}
	.section-title {
		font-size: 14px;
		font-weight: 600;
		margin-bottom: 10px;
	}
	.projects {
		margin: 0 -30px 30px;
	}
	.dump {
		margin-top: 30px;
	}
</style>
