<script lang="ts">
	import { Button, confirm, Tag, toast } from '@hyvor/design/components';
	import dayjs from 'dayjs';
	import {
		pauseOrgSending,
		pauseProjectSending,
		resumeOrgSending,
		resumeProjectSending
	} from './sudoActions';

	interface Props {
		type: 'org' | 'project';
		id: number;
		pausedAt: number | null;
	}

	let { type, id, pausedAt = $bindable() }: Props = $props();

	const noun = $derived(type === 'org' ? 'organization' : 'project');
	let loading = $state(false);

	async function toggle() {
		const pausing = pausedAt === null;

		const confirmed = await confirm({
			title: pausing ? 'Pause Sending' : 'Resume Sending',
			content: pausing
				? `New sends (and retries) from this ${noun} will be rejected by the API until sending is resumed. Emails already queued are not affected.`
				: `This ${noun} will be able to send emails again.`,
			confirmText: pausing ? 'Pause' : 'Resume',
			cancelText: 'Cancel',
			danger: pausing
		});

		if (!confirmed) return;

		loading = true;

		const call =
			type === 'org'
				? pausing
					? pauseOrgSending(id)
					: resumeOrgSending(id)
				: pausing
					? pauseProjectSending(id)
					: resumeProjectSending(id);

		call.then((res) => {
			pausedAt = res.send_paused_at;
			toast.success(pausing ? 'Sending paused' : 'Sending resumed');
		})
			.catch((e) => {
				toast.error('Failed to update: ' + e.message);
			})
			.finally(() => {
				loading = false;
			});
	}
</script>

<div class="send-pause">
	{#if pausedAt !== null}
		<Tag size="small" color="red">
			Paused {dayjs.unix(pausedAt).format('YYYY-MM-DD HH:mm')}
		</Tag>
	{:else}
		<Tag size="small" color="green">Active</Tag>
	{/if}

	<Button
		size="x-small"
		color={pausedAt === null ? 'red' : 'input'}
		disabled={loading}
		on:click={toggle}
	>
		{pausedAt === null ? 'Pause' : 'Resume'}
	</Button>
</div>

<style>
	.send-pause {
		display: flex;
		align-items: center;
		gap: 8px;
		flex-wrap: wrap;
	}
</style>
