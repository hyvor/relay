<script lang="ts">
	import type { Snippet } from 'svelte';

	interface Props {
		title: string;
		subtitle?: string;
		actions?: Snippet;
		children: Snippet;
	}

	let { title, subtitle, actions, children }: Props = $props();
</script>

<section>
	<div class="head">
		<div class="title">
			{title}
			{#if subtitle}<span class="muted">({subtitle})</span>{/if}
		</div>
		{#if actions}{@render actions()}{/if}
	</div>
	<div class="body">
		{@render children()}
	</div>
</section>

<style>
	section {
		border-bottom: 1px solid var(--border);
	}
	.head {
		display: flex;
		justify-content: space-between;
		align-items: center;
		padding-right: 40px;
	}
	.title {
		font-size: 18px;
		font-weight: 600;
		padding: 20px 40px 0;
	}
	.muted {
		color: var(--text-light);
		font-size: 13px;
		font-weight: normal;
	}
	.body {
		padding: 16px 40px 24px;
	}
</style>
