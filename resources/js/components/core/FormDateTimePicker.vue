<script setup lang="ts">
import type { DateValue } from 'reka-ui';
import { computed, ref, shallowRef, watch } from 'vue';
import { Calendar as CalendarIcon } from 'lucide-vue-next';
import { Calendar } from '@/components/ui/calendar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import {
    calendarDateToYmd,
    formatIdDateLabel,
    formatIdDateTimeLabel,
    modelValueToCalendarDate,
} from '@/lib/shadcnDateFormat';
import { formDateTimeWithinBounds, parseFormDateTime, serializeFormDateTimeParts } from '@/lib/formDateTime';

const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        modelValue: string;
        placeholder?: string;
        minDateTime?: string;
        maxDateTime?: string;
        disabled?: boolean;
        required?: boolean;
        ariaInvalid?: boolean;
        class?: string;
    }>(),
    {
        placeholder: 'Pilih tanggal dan jam',
        minDateTime: '',
        maxDateTime: '',
        disabled: false,
        required: false,
        ariaInvalid: false,
        class: '',
    }
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const open = ref(false);
const selectedDate = shallowRef<DateValue | undefined>(undefined);
const dateValue = ref('');
const timeValue = ref('');

const minimum = computed(() => parseFormDateTime(props.minDateTime));
const maximum = computed(() => parseFormDateTime(props.maxDateTime));
const minimumCalendarDate = computed(() =>
    minimum.value === null ? undefined : modelValueToCalendarDate(minimum.value.date)
);
const maximumCalendarDate = computed(() =>
    maximum.value === null ? undefined : modelValueToCalendarDate(maximum.value.date)
);
const minimumTime = computed(() => (minimum.value?.date === dateValue.value ? minimum.value.time : undefined));
const maximumTime = computed(() => (maximum.value?.date === dateValue.value ? maximum.value.time : undefined));

function syncFromModel(): void {
    const parts = parseFormDateTime(props.modelValue);
    dateValue.value = parts?.date ?? '';
    timeValue.value = parts?.time ?? '';
    selectedDate.value = modelValueToCalendarDate(dateValue.value);
}

watch(() => [props.modelValue, props.minDateTime, props.maxDateTime], syncFromModel, { immediate: true });

function emitCompleteValue(): void {
    const value = serializeFormDateTimeParts({ date: dateValue.value, time: timeValue.value });
    if (value === '') {
        emit('update:modelValue', '');
        return;
    }

    emit(
        'update:modelValue',
        formDateTimeWithinBounds({
            value,
            minDateTime: props.minDateTime,
            maxDateTime: props.maxDateTime,
        })
            ? value
            : ''
    );
}

function onCalendarUpdate(value: DateValue | undefined): void {
    selectedDate.value = value;
    dateValue.value = calendarDateToYmd(value);
    emitCompleteValue();
}

function onTimeUpdate(value: string | number): void {
    timeValue.value = String(value);
    emitCompleteValue();
}

const selectedLabel = computed(() => {
    if (dateValue.value === '') return timeValue.value || props.placeholder;
    if (timeValue.value === '') return formatIdDateLabel(dateValue.value);

    return formatIdDateTimeLabel(`${dateValue.value}T${timeValue.value}`);
});
</script>

<template>
    <div class="min-w-0">
        <Popover v-model:open="open">
            <PopoverTrigger as-child>
                <Button
                    :id="id"
                    type="button"
                    variant="outline"
                    :disabled="disabled"
                    :aria-label="label"
                    :aria-required="required || undefined"
                    :aria-invalid="ariaInvalid || undefined"
                    :class="
                        cn(
                            'h-11 w-full justify-start gap-2 px-3 text-left text-sm font-normal shadow-none',
                            !dateValue && 'text-muted-foreground',
                            props.class
                        )
                    "
                >
                    <CalendarIcon class="size-4 shrink-0 opacity-60" aria-hidden="true" />
                    <span class="truncate">{{ selectedLabel }}</span>
                </Button>
            </PopoverTrigger>
            <PopoverContent class="w-auto max-w-[min(100vw-2rem,22rem)] p-0" align="start">
                <div class="flex flex-col gap-3 p-3">
                    <Calendar
                        layout="month-and-year"
                        locale="id-ID"
                        :model-value="selectedDate"
                        :min-value="minimumCalendarDate"
                        :max-value="maximumCalendarDate"
                        initial-focus
                        @update:model-value="onCalendarUpdate"
                    />
                    <div class="border-border flex flex-col gap-1.5 border-t pt-3">
                        <Label :for="`${id}-time`" class="text-muted-foreground text-[11px] font-medium"> Jam </Label>
                        <Input
                            :id="`${id}-time`"
                            type="time"
                            step="60"
                            class="h-9 text-sm"
                            :model-value="timeValue"
                            :min="minimumTime"
                            :max="maximumTime"
                            :disabled="disabled"
                            :aria-invalid="ariaInvalid || undefined"
                            @update:model-value="onTimeUpdate"
                        />
                    </div>
                </div>
            </PopoverContent>
        </Popover>
    </div>
</template>
