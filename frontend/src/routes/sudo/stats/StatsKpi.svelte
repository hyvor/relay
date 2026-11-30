<script lang="ts">
	import { Tooltip } from '@hyvor/design/components';
	import type { Delta, Level } from './statsUtils';

	interface Props {
		title: string;
		value: string;
		hint: string;
		level?: Level;
		delta: Delta | null;
	}

	let { title, value, hint, level = 'ok', delta }: Props = $props();
</script>

<div class="kpi">
	<div class="title">
		<Tooltip text={hint} position="bottom"><span>{title}</span></Tooltip>
	</div>
	<div class="value {level}">{value}</div>
	<div class="delta">
		{#if delta}<span class={delta.cls}>{delta.text}</span>{:else}&nbsp;{/if}
	</div>
</div>

<style>
	.kpi {
		flex: 1;
		min-width: 200px;
		padding: 14px 32px;
	}
	.kpi + :global(.kpi) {
		border-left: 1px solid var(--border);
	}
	.title {
		font-size: 13px;
		color: var(--text-light);
		cursor: help;
		margin-bottom: 4px;
	}
	.value {
		font-size: 28px;
		font-weight: 600;
	}
	.value.warn {
		color: var(--orange);
	}
	.value.bad {
		color: var(--red);
	}
	.delta {
		font-size: 12px;
		margin-top: 2px;
		color: var(--text-light);
	}
	.good {
		color: var(--green);
	}
	.badc {
		color: var(--red);
	}
</style>
