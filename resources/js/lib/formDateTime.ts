import { parseDate } from '@internationalized/date';

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;
const TIME_PATTERN = /^([01]\d|2[0-3]):([0-5]\d)$/;
const FORM_DATE_TIME_PATTERN = /^(\d{4}-\d{2}-\d{2})T([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d)(?:\.\d{1,3})?)?\+07:00$/;

export interface IFormDateTimeParts {
    date: string;
    time: string;
}

export interface IFormDateTimeBounds {
    value: string;
    minDateTime?: string;
    maxDateTime?: string;
}

export type TFormDateTimeBoundEdge = 'min' | 'max';

function isValidDate(value: string): boolean {
    if (!DATE_PATTERN.test(value)) return false;

    try {
        parseDate(value);
        return true;
    } catch {
        return false;
    }
}

/**
 * Parses a stored form datetime without converting its Asia/Jakarta wall-clock date.
 */
export function parseFormDateTime(value: string): IFormDateTimeParts | null {
    const match = FORM_DATE_TIME_PATTERN.exec(value);
    if (match === null) return null;

    const date = match[1];
    const hour = match[2];
    const minute = match[3];
    if (!date || !hour || !minute || !isValidDate(date)) return null;

    return { date, time: `${hour}:${minute}` };
}

/**
 * Builds the backend contract value only when a valid date and time are both present.
 */
export function serializeFormDateTimeParts({ date, time }: IFormDateTimeParts): string {
    if (!isValidDate(date) || !TIME_PATTERN.test(time)) return '';

    return `${date}T${time}:00+07:00`;
}

/**
 * Converts a datetime-local boundary into the backend's explicit WIB offset.
 */
export function serializeFormDateTimeInput(value: string): string | null {
    if (value === '') return '';

    const match = /^(\d{4}-\d{2}-\d{2})T([01]\d|2[0-3]):([0-5]\d)$/.exec(value);
    if (match === null) return null;

    const date = match[1];
    const hour = match[2];
    const minute = match[3];
    if (!date || !hour || !minute || !isValidDate(date)) return null;

    return `${date}T${hour}:${minute}:00+07:00`;
}

/**
 * Formats a valid stored WIB datetime for a datetime-local boundary input.
 */
export function formDateTimeInputValue(value: string): string {
    const parts = parseFormDateTime(value);

    return parts === null ? '' : `${parts.date}T${parts.time}`;
}

/**
 * Checks inclusive datetime bounds as full instants; invalid configured bounds fail closed.
 */
export function formDateTimeWithinBounds({ value, minDateTime, maxDateTime }: IFormDateTimeBounds): boolean {
    if (parseFormDateTime(value) === null) return false;

    const valueTime = Date.parse(value);
    if (!Number.isFinite(valueTime)) return false;

    if (minDateTime) {
        if (parseFormDateTime(minDateTime) === null || valueTime < Date.parse(minDateTime)) return false;
    }

    if (maxDateTime) {
        if (parseFormDateTime(maxDateTime) === null || valueTime > Date.parse(maxDateTime)) return false;
    }

    return true;
}

/**
 * Keeps calendar bounds equivalent when switching a date field between date-only and datetime modes.
 */
export function convertFormDateBound(value: string, withTime: boolean, edge: TFormDateTimeBoundEdge): string {
    if (withTime) {
        if (!isValidDate(value)) return value;

        const time = edge === 'min' ? '00:00' : '23:59';
        return `${value}T${time}:00+07:00`;
    }

    return parseFormDateTime(value)?.date ?? value;
}
