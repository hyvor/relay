import type { Send, SendContent, SendRecipientStatus } from '../../types';
import consoleApi from '../consoleApi.svelte';

export function getSends(
	status: SendRecipientStatus | null,
	from: string | null,
	to: string | null,
	subject: string | null,
	date_from: string | null,
	date_to: string | null,
	limit: number,
	before_id: number | null
) {
	return consoleApi.get<Send[]>({
		endpoint: 'sends',
		data: {
			status,
			from,
			to,
			subject,
			date_from,
			date_to,
			limit,
			before_id: before_id
		}
	});
}

export function getEmailByUuid(uuid: string) {
	return consoleApi.get<Send>({
		endpoint: `sends/uuid/${uuid}`
	});
}

export function getEmailContent(uuid: string) {
	return consoleApi.get<SendContent>({
		endpoint: `sends/uuid/${uuid}/content`
	});
}

export function retrySend(sendId: number, sendAfter?: number, recipientIds?: number[]) {
	const data: Record<string, any> = {};
	if (sendAfter !== undefined) data.send_after = sendAfter;
	if (recipientIds !== undefined) data.recipient_ids = recipientIds;
	return consoleApi.post<{ retried_recipients: number; send: Send }>({
		endpoint: `sends/${sendId}/retry`,
		data
	});
}
