import type { Kyc, Send } from '../console/types';

export interface SudoInitResponse {
	config: SudoConfig;
	instance: Instance;
	servers: Server[];
	ip_addresses: IpAddress[];
}

export interface SudoConfig {
	app_version: string;
	deployment: 'cloud' | 'on-prem';
	instance: string;
	blacklists: Blacklist[];
	default_warmup_schedule: number[];
	stats_thresholds: StatsThresholds;
	user: {
		id: number;
		name: string;
		email: string;
		picture_url: string | null;
	};
}

export interface StatsThreshold {
	warn: number;
	bad: number;
}

export interface StatsThresholds {
	bounce: StatsThreshold;
	complaint: StatsThreshold;
	infrastructure_bounce: StatsThreshold;
	deferred: StatsThreshold;
	min_volume_for_alerts: number;
}

export interface Instance {
	domain: string;
	dkim_host: string;
	dkim_txt_value: string;
}

export interface Server {
	id: number;
	created_at: number;
	hostname: string;
	last_ping_at?: number | null;
	is_alive: boolean;
	api_workers: number;
	email_workers: number;
	webhook_workers: number;
	incoming_workers: number;
}

export interface IpAddress {
	id: number;
	created_at: number;
	server_id: number;
	ip_address: string;
	private_ip_address: string | null;
	ptr: string;
	queue: Queue | null;
	is_ptr_forward_valid: boolean;
	is_ptr_reverse_valid: boolean;
	current_warmup_schedule: WarmupSchedule | null;
}

export type QueueType = 'transactional' | 'distributional' | 'dedicated';

export interface Queue {
	id: number;
	created_at: number;
	updated_at: number;
	type: QueueType;
	name: string;
	full_name: string; // type:name
	dedicated_organization_id: number | null;
	projects_count: number | null;
}

export interface Blacklist {
	id: string;
	name: string;
	dns_lookup_domain: string;
	removal_url: string | null;
}

export interface HealthCheckResult<T extends HealthCheckName = HealthCheckName> {
	passed: boolean;
	data: HealthCheckData[T];
	checked_at: string;
	duration_ms: number;
}

export interface HealthCheckData {
	all_active_ips_have_correct_ptr: {
		invalid_ptrs: Array<{
			ip: string;
			forward_valid: boolean;
			forward_error: string | null;
			reverse_valid: boolean;
			reverse_error: string | null;
		}>;
	};
	all_queues_have_at_least_one_ip: {
		queues_without_ip: string[];
	};
	instance_dkim_correct: {
		error: string;
		expected?: string;
		actual?: string;
	};
	all_ips_are_in_spf_record: {
		invalid_ips: string[];
	};
	none_of_the_ips_are_on_known_blacklists: {
		lists: Record<string, Record<string, BlacklistIpResult>>;
	};
	no_unread_infrastructure_bounces: {
		unread_count: number;
	};
	dns_server_pointed: {
		error: string;
	};
	nat_private_ips: {
		invalid_nats: Array<{
			server_hostname: string;
			private_ip: string;
			expected_public_ip: string;
			resolved_public_ip: string | null;
			error: string | null;
		}>;
		stale_servers: string[];
	};
}

export interface BlacklistIpResult {
	duration_ms: number;
	status: 'ok' | 'blocked' | 'error';
	resolved_ip?: string;
	error?: string;
}

export type HealthCheckName = keyof HealthCheckData;

export interface HealthCheckResults {
	last_checked_at: number | null;
	results: {
		[key in HealthCheckName]: HealthCheckResult<key>;
	};
}

// DNS Records
export interface DnsRecord {
	id: number;
	created_at: number;
	updated_at: number;
	type: DnsRecordType;
	subdomain: string;
	content: string;
	ttl: number;
	priority: number;
}

export interface DefaultDnsRecord {
	type: DnsRecordType;
	host: string;
	content: string;
	ttl: number;
	priority: number;
}

export type DnsRecordType = 'A' | 'AAAA' | 'CNAME' | 'MX' | 'TXT';

// Debug

export interface DebugIncomingEmail {
	id: number;
	created_at: number;
	type: 'bounce' | 'complaint';
	status: 'success' | 'failed';
	raw_email: string;
	mail_from: string;
	rcpt_to: string;
	parsed_data?: Record<string, any> | null;
	error_message?: string | null;
}

export interface InfrastructureBounce {
	id: number;
	created_at: number;
	is_read: boolean;
	smtp_code: number;
	smtp_enhanced_code: string;
	smtp_message: string;
	send_recipient_id: number;
	send_uuid: string | null;
	recipient_email: string | null;
}

export interface TlsCertificate {
	id: number;
	created_at: number;
	type: 'mail';
	domain: string;
	status: 'pending' | 'failed' | 'active' | 'expired' | 'revoked';
	valid_from: number | null;
	valid_to: number | null;
}

// Sends

export interface SendProjectSummary {
	id: number;
	name: string;
}

export interface SudoSend extends Send {
	project_id: number;
}

export interface SudoSendsResponse {
	sends: SudoSend[];
	projects: SendProjectSummary[];
}

export interface SudoSendResponse {
	send: Send;
	project: SendProjectSummary;
}

export interface SudoProject {
	id: number;
	name: string;
	created_at: number;
	updated_at: number;
	organization_id: number | null;
	send_type: 'transactional' | 'distributional';
	queue: Queue | null;
	send_paused_at: number | null;
}

export interface Organization {
	id: number;
	name: string;
	billing_email: string | null;
	billing_address: {
		country: string | null;
	} | null;
}

export interface SudoProjectsResponse {
	projects: SudoProject[];
	orgs: Organization[];
}

export interface SudoProjectResponse {
	project: SudoProject;
	org: Organization | null;
}

/**
 * An organization as Relay sees it.
 * `org` is null when the details could not be resolved from HYVOR core.
 */
export interface SudoOrg {
	id: number;
	org: Organization | null;
	projects_count: number;
	send_paused_at: number | null;
}

export interface SudoOrgResponse {
	org: SudoOrg;
	projects: SudoProject[];
}

// KYC

export type { KycStatus, KycAccountType, KycContentOwnership } from '../console/types';
export type KycSortBy = 'status' | 'created_at';

export interface SudoKyc extends Kyc {
	organization_id: number;
	note: string | null;
}

export interface SudoKycsResponse {
	kycs: SudoKyc[];
	orgs: Organization[];
}

export type WarmupStatus = 'warming' | 'warmed' | 'cancelled';

export interface WarmupSchedule {
	id: number;
	ip_address: string;
	status: WarmupStatus;
	started_date: number;
	sent_today: number;
	max_today: number;
	schedule: number[];
	results: number[];
	created_at: number;
	updated_at: number;
	ip_address_id: number;
}

export interface SudoStatsRates {
	accepted: number;
	deferred: number;
	bounce: number;
	bounce_recipient: number;
	bounce_infrastructure: number;
	bounce_unknown: number;
	complaint: number;
	suppressed: number;
	failed: number;
}

export interface SudoStatsCounts {
	sends: number;
	send_recipients: number;
	accepted: number;
	deferred: number;
	bounced: number;
	bounced_recipient: number;
	bounced_infrastructure: number;
	bounced_unknown: number;
	complained: number;
	suppressed: number;
	failed: number;
	rates: SudoStatsRates;
}

export interface SudoStatsTotals extends SudoStatsCounts {
	projects: number;
}

export interface SudoStatsDaily extends SudoStatsCounts {
	date: string;
}

export interface SudoStatsIp extends SudoStatsCounts {
	attempted: number;
	id: number;
}

export interface SudoStatsProject extends SudoStatsCounts {
	id: number;
	name: string;
}

export interface SudoStats {
	period: 'today' | '7d' | '30d' | '1y' | 'custom';
	start_date: string;
	end_date: string;
	totals: SudoStatsTotals;
	previous_totals: SudoStatsTotals;
	daily: SudoStatsDaily[];
	ips: SudoStatsIp[];
	projects: SudoStatsProject[];
}
