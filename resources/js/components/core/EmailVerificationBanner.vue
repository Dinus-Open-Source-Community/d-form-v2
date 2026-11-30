<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Mail, X } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { readStorage, writeStorage } from '@/adapters/browser/storage';
import { notice as verificationNotice } from '@/routes/verification';

/** Kunci sesi "Ingatkan nanti": banner kembali muncul di sesi browser berikutnya. */
const DISMISS_STORAGE_KEY = 'email-verification-banner-dismissed';

const page = usePage();

const isDismissed: Ref<boolean> = ref<boolean>(readStorage({ area: 'session', key: DISMISS_STORAGE_KEY }) === '1');

const isAnimating = ref(false);
let animationTimeout: ReturnType<typeof setTimeout> | undefined;
watch(
    () => page.url,
    () => {
        if (!isVisible.value) return;

        clearTimeout(animationTimeout);

        isAnimating.value = false;

        requestAnimationFrame(() => {
            isAnimating.value = true;

            animationTimeout = setTimeout(() => {
                isAnimating.value = false;
            }, 1000);
        });
    }
);

const user = computed(() => page.props.auth.user);

/** Hanya akun yang emailnya belum terverifikasi dan belum memilih "Ingatkan nanti". */
const isVisible: ComputedRef<boolean> = computed<boolean>(
    () => user.value !== null && user.value.email_verified_at === null && !isDismissed.value
);

function dismiss(): void {
    writeStorage({ area: 'session', key: DISMISS_STORAGE_KEY, value: '1' });
    isDismissed.value = true;
}
</script>

<template>
    <div v-if="isVisible" :class="['bg-primary/5 border-primary/10 border-b', isAnimating && 'animate-color-flash']">
        <div class="mx-auto flex w-full max-w-7xl items-center justify-between gap-4 px-4 py-3 md:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <div class="bg-primary/10 text-primary rounded-full p-1.5">
                    <Mail class="size-5" />
                </div>
                <div class="flex flex-col">
                    <p class="text-foreground text-sm font-semibold">Verifikasi email Anda</p>
                    <p class="text-muted-foreground text-xs">Aktifkan akun Anda untuk mengakses semua fitur.</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <Button as-child variant="default" size="sm" class="hidden sm:flex">
                    <Link :href="verificationNotice.url()" data-testid="email-verification-cta"> Verifikasi </Link>
                </Button>

                <button
                    type="button"
                    data-testid="email-verification-dismiss"
                    class="text-muted-foreground hover:bg-primary/10 rounded-full p-2 transition-colors"
                    aria-label="Tutup"
                    @click="dismiss"
                >
                    <X class="size-5" />
                </button>
            </div>
        </div>
        <div class="border-primary/10 border-t px-4 py-2 sm:hidden">
            <Button as-child variant="default" size="sm" class="w-full">
                <Link :href="verificationNotice.url()" data-testid="email-verification-cta"> Verifikasi sekarang </Link>
            </Button>
        </div>
    </div>
</template>
