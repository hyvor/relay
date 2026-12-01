import { derived, writable } from "svelte/store";
import type { AppConfig } from "../../types";
import type { CloudContextOrganization, ResolvedLicense } from '@hyvor/design/cloud';

import type { KycStatus } from '../../types';

export const kycStatusStore = writable<KycStatus | null>(null);
export const selectingProject = writable(false);
export const authOrganizationStore = writable<CloudContextOrganization>();
export const resolvedLicenseStore = writable<ResolvedLicense | null>(null);

// usage of the current organization from /init (cloud only). limits come from the license
export interface OrgUsage {
	emails: number;
	projects: number;
	domains: number;
}
export const orgUsageStore = writable<OrgUsage | null>(null);

// limits of the current organization (-1 = unlimited), derived from the license
export interface OrgLimits {
	projects: number;
	projects_used: number;
	domains: number;
	domains_used: number;
}
export const orgLimitsStore = derived(
	[resolvedLicenseStore, orgUsageStore],
	([$license, $usage]): OrgLimits | null => {
		if (!$usage) return null;
		const l = $license?.license as Record<string, unknown> | null | undefined;
		const limit = (key: string) => {
			const v = l?.[key];
			return typeof v === 'number' ? v : -1;
		};
		return {
			projects: limit('projects'),
			projects_used: $usage.projects,
			domains: limit('domains'),
			domains_used: $usage.domains
		};
	}
);

export function updateOrgUsage(key: 'projects' | 'domains', delta: number) {
	orgUsageStore.update((u) => (u ? { ...u, [key]: Math.max(0, u[key] + delta) } : u));
}

let appConfig = {} as AppConfig;

export function setAppConfig(config: AppConfig) {
    appConfig = config;
}

export function getAppConfig() {
    return appConfig;
}
