import { get } from 'svelte/store';
import { ipAddressesStore, sudoConfigStore } from '../sudoStore';
import type { SudoStatsCounts, StatsThreshold, StatsThresholds } from '../sudoTypes';

export type Period = 'today' | '7d' | '30d' | '1y' | 'custom';
export type Level = 'ok' | 'warn' | 'bad';

// ---- formatting ----
const nf = new Intl.NumberFormat('en-US');
const compact = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });

export const num = (n: number) => nf.format(n || 0);
export const compactNum = (n: number) => compact.format(n || 0);
export const pct = (r: number, digits = 2) => ((r || 0) * 100).toFixed(digits) + '%';

export function isoDate(d: Date) {
	const p = (n: number) => String(n).padStart(2, '0');
	return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

// ---- health levels (thresholds are defined in the backend: StatsThresholds.php) ----
export function thresholds(): StatsThresholds {
	return get(sudoConfigStore).stats_thresholds;
}

function level(rate: number, t: StatsThreshold): Level {
	return rate >= t.bad ? 'bad' : rate >= t.warn ? 'warn' : 'ok';
}

export const bounceLevel = (r: number) => level(r, thresholds().bounce);
export const complaintLevel = (r: number) => level(r, thresholds().complaint);
export const infraLevel = (r: number) => level(r, thresholds().infrastructure_bounce);
export const deferLevel = (r: number) => level(r, thresholds().deferred);

// ---- change vs previous period ----
export interface Delta {
	text: string;
	cls: '' | 'good' | 'badc';
}

/** `lowerIsBetter` flips the color */
export function delta(cur: number, prev: number, lowerIsBetter = true): Delta | null {
	if (!prev && !cur) return null;
	if (!prev) return { text: 'new', cls: '' };
	const change = (cur - prev) / prev;
	if (Math.abs(change) < 0.005) return { text: '±0%', cls: '' };
	const up = change > 0;
	const good = lowerIsBetter ? !up : up;
	return {
		text: (up ? '▲ ' : '▼ ') + Math.abs(change * 100).toFixed(0) + '%',
		cls: good ? 'good' : 'badc'
	};
}

// ---- labels ----
export function periodLabel(p: Period, start?: string, end?: string) {
	if (p === 'custom') return start && end ? `${start} → ${end}` : 'custom period';
	return { today: 'today', '7d': 'last 7 days', '30d': 'last 30 days', '1y': 'last year' }[p];
}

export function prevLabel(p: Period) {
	if (p === 'custom') return 'the previous period of equal length';
	return {
		today: 'yesterday',
		'7d': 'previous 7 days',
		'30d': 'previous 30 days',
		'1y': 'previous year'
	}[p];
}

// ---- funnel ----
export function funnel(t: SudoStatsCounts) {
	const base = t.send_recipients || 1;
	return [
		{ label: 'Submitted', value: t.send_recipients, cls: 'f-grey' },
		{ label: 'Suppressed', value: t.suppressed, cls: 'f-orange' },
		{ label: 'Accepted', value: t.accepted, cls: 'f-green' },
		{ label: 'Deferred', value: t.deferred, cls: 'f-grey' },
		{ label: 'Bounced', value: t.bounced, cls: 'f-red' },
		{ label: 'Complained', value: t.complained, cls: 'f-blue' },
		{ label: 'Failed', value: t.failed, cls: 'f-purple' }
	].map((f) => ({ ...f, width: Math.max(1, (f.value / base) * 100) }));
}

export function ipAddress(id: number) {
	return get(ipAddressesStore).find((i) => i.id === id)?.ip_address ?? `#${id}`;
}
