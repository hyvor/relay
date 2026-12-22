export interface AppConfig {
	deployment: 'cloud' | 'on-prem';

	hyvor: {
		instance: string;
	};

	user: {
		id: number;
		name: string;
		email: string;
		picture_url: string | null;
		is_sudo: boolean;
	};

	app: {
		system_project_id: number;
		send_restricted: boolean;
		webhook: {
			events: string[];
		};
		api_keys: {
			scopes: string[];
		};
		compliance: {
			rates: {
				bounce_rate_warning: number; // 0.02 for 2%
				bounce_rate_error: number;
				complaint_rate_warning: number; // 0.05 for 5%
				complaint_rate_error: number;
			};
		};
	};
}

export type Scope =
	| 'project.read'
	| 'project.write'
	| 'sends.read'
	| 'sends.write'
	| 'sends.send'
	| 'domains.read'
	| 'domains.write'
	| 'webhooks.read'
	| 'webhooks.write'
	| 'api_keys.read'
	| 'api_keys.write'
	| 'suppressions.read'
	| 'suppressions.write'
	| 'analytics.read';

export interface ProjectUser {
	id: number;
	created_at: number;
	scopes: Scope[];
	project: Project;
	user: ProjectUserMiniObject;
}

export type Project = {
	id: number;
	name: string;
	created_at: string;
	send_type: ProjectSendType;
};

export type ProjectSendType = 'transactional' | 'distributional';

export type Send = {
	id: number;
	uuid: string;
	created_at: number;
	from_address: string;
	from_name: string | null;
	subject: string | null;
	headers: Record<string, string>;
	size_bytes: number;
	queued: boolean;
	send_after: number;
	ip_address: string | null;

	recipients: SendRecipient[];
	attempts: SendAttempt[];
	feedback: SendFeedback[];

	project?: {
		id: number;
		name: string;
	};
};

export type SendContent = {
	body_html: string | null;
	body_text: string | null;
	headers: Record<string, string[]>;
	raw: string;
};

export type SendRecipientStatus =
	'queued' | 'accepted' | 'deferred' | 'bounced' | 'suppressed' | 'failed' | 'complained';

export type SendAttemptRecipientStatus = 'accepted' | 'deferred' | 'bounced' | 'failed';

export interface SendRecipient {
	id: number;
	type: 'to' | 'cc' | 'bcc';
	address: string;
	name: string;
	status: SendRecipientStatus;
}

export type SendAttemptStatus = 'accepted' | 'deferred' | 'bounced' | 'failed' | 'partial';

export interface SendAttempt {
	created_at: number;
	status: SendAttemptStatus;
	try_count: number;
	domain: string;
	resolved_mx_hosts: string[];
	responded_mx_host: string | null;
	smtp_conversations: Record<string, SmtpConversation>;
	duration_ms: number;
	recipients: SendAttemptRecipient[];
}

export interface SendAttemptRecipient {
	id: number;
	created_at: number;
	recipient_id: number;
	status: SendAttemptRecipientStatus;
	smtp_code: number;
	smtp_enhanced_code: string;
	smtp_message: string;
	is_suppressed: boolean;
}

export interface SendFeedback {
	id: number;
	created_at: number;
	type: 'bounce' | 'complaint';
	recipient_id: number;
	debug_incoming_email_id: number;
	bounce_reason: 'recipient' | 'infrastructure' | 'unknown' | null;
}

export interface SmtpConversation {
	start_time: string;
	network_error: string; // empty if no error
	steps: SmtpStep[];
}

export interface SmtpStep {
	name: 'dial' | 'helo' | 'mail' | 'rcpt' | 'data' | 'data_close' | 'reset' | 'quit';
	duration: string;
	command: string;
	reply_code: number;
	reply_text: string;
}

export type DateFilterPreset = 'today' | 'yesterday' | 'this_week' | 'custom' | null;

export interface StatusOption {
	value: SendRecipientStatus | null;
	label: string;
}

export type RetrySendFn = (
	sendId: number,
	sendAfter?: number,
	recipientIds?: number[]
) => Promise<{ retried_recipients: number; send: Send }>;

export type ApiKey = {
	id: number;
	name: string;
	scopes: string[];
	allowed_ips: string[];
	key?: string;
	created_at: number;
	is_enabled: boolean;
	last_accessed_at?: number;
};

export type Webhook = {
	id: number;
	url: string;
	description: string;
	events: string[];
	secret?: string;
};

export type WebhookDeliveryStatus = 'pending' | 'processing' | 'delivered' | 'failed';

export type WebhookDelivery = {
	id: number;
	url: string;
	event: string;
	status: WebhookDeliveryStatus;
	response: string;
	response_code: number | null;
	try_count: number;
	created_at: number;
	request_body: string;
};

export type SuppressionReason = 'bounce' | 'complaint';

export type Suppression = {
	id: number;
	email: string;
	reason: SuppressionReason;
	description: string | null;
	created_at: number;
};

export type Domain = {
	id: number;
	created_at: number;
	domain: string;
	status: 'pending' | 'active' | 'warning' | 'suspended';
	dkim_selector: string;
	dkim_host: string;
	dkim_public_key: string;
	dkim_txt_value: string;
	dkim_checked_at?: number;
	dkim_error_message?: string;
};

export interface AnalyticsStats {
	sends: number;
	bounce_rate: number;
	complaint_rate: number;
}

export type KycAccountType = 'individual' | 'business';

export type KycContentOwnership = 'self' | 'third_party';

export type KycPlan = 'starter' | 'pro';

export type KycStatus = 'pending' | 'approved' | 'rejected' | 'stale';

export interface Kyc {
	id: number;
	created_at: number;
	updated_at: number;
	account_type: KycAccountType;
	name: string;
	country: string;
	address: string;
	content_ownership: KycContentOwnership[];
	sending_transactional: boolean;
	sending_distributional: boolean;
	use_case: string;
	website: string;
	email: string;
	plan: KycPlan;
	status: KycStatus;
	reject_reason: string | null;
}

export interface ProjectUserMiniObject {
	id: number;
	name: string;
	email: string;
	username: string | null;
	picture_url: string | null;
}
