<script lang="ts">
	import { goto } from '$app/navigation';
	import {
		Button,
		Callout,
		FormControl,
		Loader,
		Radio,
		SplitControl,
		TextInput,
		Validation,
		toast
	} from '@hyvor/design/components';
	import IconCaretLeft from '@hyvor/icons/IconCaretLeft';
	import { createProject } from '../lib/actions/projectActions';
	import {
		addProjectUser,
		getProjectUsers,
		setCurrentProjectUser
	} from '../lib/stores/projectStore.svelte';
	import IconExclamationCircle from '@hyvor/icons/IconExclamationCircle';
	import { getAppConfig, orgLimitsStore, updateOrgUsage } from '../lib/stores/consoleStore';
	import {
		ResourceCreator,
		UpgradeModal,
		type CloudContextOrganization,
		getCloudContext
	} from '@hyvor/design/cloud';

	let name = $state('');
	let sendType: 'transactional' | 'distributional' = $state('transactional');

	let nameError: string | null = $state(null);

	let isCreating = $state(false);
	let showUpgrade = $state(false);

	const projectLimitReached = $derived(
		getAppConfig().deployment === 'cloud' &&
			$orgLimitsStore !== null &&
			$orgLimitsStore.projects >= 0 &&
			$orgLimitsStore.projects_used >= $orgLimitsStore.projects
	);
	let cloudContext = getCloudContext();
	let projectUsers = getProjectUsers();

	function handleBack() {
		if (projectUsers.length > 0) {
			goto('/console');
		} else {
			goto('/');
		}
	}

	function handleNameInput(e: any) {
		nameError = null;

		const value = e.target.value;
	}

	async function handleCreate(organization: CloudContextOrganization) {
		if (projectLimitReached) {
			return false;
		}

		let valid = true;
		if (name.trim() === '') {
			nameError = 'Name is required';
			valid = false;
		}

		if (!valid) {
			return false;
		}

		isCreating = true;

		createProject(name, sendType)
			.then((res) => {
				toast.success('Project created successfully');
				updateOrgUsage('projects', 1);
				addProjectUser(res.project_user);
				setCurrentProjectUser(res.project_user);
				goto('/console/' + res.project.id);
			})
			.catch((e) => {
				toast.error(e.message);
			})
			.finally(() => {
				isCreating = false;
			});

		return true; // TODO
	}
</script>

<ResourceCreator
	title="Start a new project"
	resourceTitle="Project"
	cta="Create Project"
	onback={handleBack}
	oncreate={handleCreate}
	ctaDisabled={projectLimitReached || name.trim() === ''}
>
	{#if projectLimitReached}
		<div class="limit-reached">
			<Callout type="warning">
				{#snippet icon()}
					<IconExclamationCircle />
				{/snippet}
				{#snippet title()}
					<div>Project limit reached</div>
				{/snippet}
				<div>
					Your organization has reached the maximum number of projects ({$orgLimitsStore?.projects})
					allowed in your plan. Upgrade your plan to create a new project.
				</div>
				<div class="actions">
					<Button size="small" on:click={() => (showUpgrade = true)}>Upgrade</Button>
				</div>
			</Callout>
		</div>
	{/if}

	<SplitControl label="Name" caption="Simply to identify it later." column>
		<FormControl>
			<TextInput
				block
				bind:value={name}
				on:input={handleNameInput}
				on:keydown={(e) => e.key === 'Enter' && handleCreate(cloudContext.organization!)}
				maxlength={255}
				state={nameError ? 'error' : undefined}
				autofocus
			/>

			{#if nameError}
				<Validation state="error">
					{nameError}
				</Validation>
			{/if}
		</FormControl>
	</SplitControl>

	<SplitControl label="Sending Type" caption="What type of emails will you send?" column>
		<div class="type-wrap">
			<FormControl>
				<Radio bind:group={sendType} name="type" value="transactional">
					<div class="td">
						<div class="t">Transactional</div>
						<div class="d">
							These emails are sent to users after they take certain actions, like
							creating an account, resetting a password, or confirming a purchase.
						</div>
					</div>
				</Radio>
				<Radio bind:group={sendType} name="type" value="distributional">
					<div class="td">
						<div class="t">Distributional</div>
						<div class="d">
							These emails are sent to many people at once, like newsletters, product
							updates, or marketing campaigns.
						</div>
					</div>
				</Radio>
			</FormControl>
		</div>
	</SplitControl>
</ResourceCreator>

{#if showUpgrade}
	<UpgradeModal bind:show={showUpgrade} focus="projects" />
{/if}

<style>
	.limit-reached {
		margin-bottom: 20px;
	}

	.actions {
		margin-top: 10px;
	}

	.type-wrap :global(label) {
		height: initial;
	}

	.td .d {
		font-size: 14px;
		color: var(--text-light);
		font-weight: normal;
		margin-top: 3px;
	}
</style>
