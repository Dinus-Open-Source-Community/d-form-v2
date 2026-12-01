<script setup lang="ts">
import { Button } from '@/components/ui/button';
import ProviderBrandIcon from '@/components/core/ProviderBrandIcon.vue';
import { redirect as redirectToGoogle } from '@/actions/App/Http/Controllers/Auth/OAuth/GoogleController';
import { redirect as redirectToGithub } from '@/actions/App/Http/Controllers/Auth/OAuth/GithubController';
import { redirect as redirectToDoscomSso } from '@/actions/App/Http/Controllers/Auth/OAuth/DoscomSsoController';
import { assignUrl } from '@/adapters/browser/navigation';

function goToDoscomSso() {
    assignUrl(redirectToDoscomSso.url());
}

function goToGoogle() {
    assignUrl(redirectToGoogle.url());
}

function goToGithub() {
    assignUrl(redirectToGithub.url());
}
</script>

<template>
    <div>
        <div class="my-6 flex items-center gap-3">
            <span class="bg-border h-px flex-1"></span>
            <span class="text-muted-foreground text-[11px] font-medium tracking-[0.16em] uppercase"
                >atau lanjutkan dengan</span
            >
            <span class="bg-border h-px flex-1"></span>
        </div>

        <div class="space-y-3">
            <Button variant="outline" class="w-full" @click="goToDoscomSso">
                <ProviderBrandIcon provider="doscom-sso" />
                <span>Doscom SSO</span>
            </Button>

            <div class="grid grid-cols-2 gap-3">
                <Button variant="outline" class="w-full" @click="goToGoogle">
                    <ProviderBrandIcon provider="google" />
                    <span>Google</span>
                </Button>

                <Button variant="outline" class="w-full" @click="goToGithub">
                    <ProviderBrandIcon provider="github" />
                    <span>GitHub</span>
                </Button>
            </div>
        </div>
    </div>
</template>
