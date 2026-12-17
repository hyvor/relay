<script lang="ts">
	import { Tag } from '@hyvor/design/components';
	import { flagByCountryCode } from '#lib/helpers/countryCode.ts';
	import type { SudoOrg } from '../sudoTypes';

	interface Props {
		org: SudoOrg;
	}

	let { org }: Props = $props();
</script>

<a class="row" href="/sudo/orgs/{org.id}">
	<div class="muted">#{org.id}</div>
	<div>
		{#if org.org}
			<div class="name">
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
		{:else}
			<span class="muted">Unknown organization</span>
		{/if}
	</div>
	<div>{org.projects_count}</div>
	<div>
		{#if org.send_paused_at !== null}
			<Tag size="x-small" color="red">Paused</Tag>
		{:else}
			<Tag size="x-small" color="green">Active</Tag>
		{/if}
	</div>
</a>

<style>
	.row {
		display: grid;
		grid-template-columns: 0.7fr 3fr 1fr 1fr;
		gap: 15px;
		align-items: start;
		padding: 15px 30px;
		text-align: left;
		width: 100%;
		word-break: break-word;
		font-size: 14px;
	}
	.row:hover {
		background: var(--hover);
	}
	.name {
		font-weight: 600;
	}
	.muted {
		color: var(--text-light);
		font-size: 13px;
	}
</style>
