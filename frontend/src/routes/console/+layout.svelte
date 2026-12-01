<script lang="ts">
	import { ConsoleLoader, toast } from '@hyvor/design/components';
	import { onMount } from 'svelte';
	import type { AppConfig, KycStatus, ProjectUser } from './types';
	import consoleApi from './lib/consoleApi.svelte';
	import {
		authOrganizationStore,
		getAppConfig,
		kycStatusStore,
		orgUsageStore,
		resolvedLicenseStore,
		setAppConfig,
		type OrgUsage
	} from './lib/stores/consoleStore';
	import { setCurrentProjectUser, setProjectUsers } from './lib/stores/projectStore.svelte';
	import { page } from '$app/state';
	import {
		CloudContext,
		type CloudContextOrganization,
		type CloudContextUser,
		HyvorBar,
		type ResolvedLicense
	} from '@hyvor/design/cloud';
	import { goto } from '$app/navigation';
	import { get } from 'svelte/store';

	interface Props {
		children?: import('svelte').Snippet;
	}

	let { children }: Props = $props();

	interface InitResponse {
		config: AppConfig;
		project_users: ProjectUser[];
		organization: CloudContextOrganization;
		kyc_status: KycStatus | null;
		resolved_license: ResolvedLicense | null;
		usage: OrgUsage | null;
	}

	let isLoading = $state(true);

	function startConsole(switchingOrg = false) {
		isLoading = true;

		consoleApi
			.get<InitResponse>({
				userApi: true,
				endpoint: 'init'
			})
			.then((res) => {
				setAppConfig(res.config);
				setProjectUsers(res.project_users);
				authOrganizationStore.set(res.organization);
				kycStatusStore.set(res.kyc_status ?? null);
				resolvedLicenseStore.set(res.resolved_license ?? null);
				orgUsageStore.set(res.usage ?? null);

				function getProjectId(): number | undefined {
					const projectId = page.params.id;
					return projectId ? Number(projectId) : res.project_users[0]?.project.id;
				}

				const projectId = getProjectId();
				const userProject = res.project_users.find((pu) => pu.project.id === projectId);

				if (userProject) {
					setCurrentProjectUser(userProject);
				} else {
					goto('/console/new');
				}

				if (switchingOrg && !page.url.pathname.startsWith('/console/new')) {
					goto('/console');
				}

				isLoading = false;
			})
			.catch((err) => {
				if (err.code === 401) {
					const toPage = page.url.searchParams.has('signup') ? 'signup' : 'login';
					const url = new URL(err.data[toPage + '_url'], location.origin);
					url.searchParams.set('redirect', location.href);
					location.href = url.toString();
				} else {
					toast.error(err.message);
				}
			});
	}

	onMount(startConsole);
</script>

<svelte:head>
	<title>Console | Hyvor Relay</title>
	<meta name="robots" content="noindex" />
</svelte:head>

<main>
	{#if isLoading}
		<ConsoleLoader logo="/img/logo.svg" size={80} />
	{:else}
		<CloudContext
			context={{
				component: 'relay',
				deployment: getAppConfig().deployment,
				instance:
					getAppConfig().deployment === 'cloud' ? getAppConfig().hyvor.instance : '',
				license: get(resolvedLicenseStore),
				organization: get(authOrganizationStore),
				user: getAppConfig().user,
				callbacks: {
					onOrganizationSwitch: (switcher) => {
						isLoading = true;

						switcher
							.then((_org) => {
								startConsole(true);
							})
							.catch(() => {
								isLoading = false;
							});
					}
				}
			}}
		>
			<HyvorBar logo="/img/logo.svg" />
			{@render children?.()}
		</CloudContext>
	{/if}
</main>

<style>
	main {
		display: flex;
		flex-direction: column;
		width: 100%;
		height: 100vh;
	}

	.full-loader {
		width: 100%;
		height: 100%;
		display: flex;
		justify-content: center;
		align-items: center;
	}
</style>
