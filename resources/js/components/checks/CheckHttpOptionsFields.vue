<script setup lang="ts">
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';

export type HttpOptionsConfig = {
    method: string;
    expected_status: number | '';
    follow_redirects: boolean;
    verify_tls: boolean;
    keyword: string;
    keyword_mode: 'present' | 'absent';
    json_path: string;
    json_expected: string;
    headers_text: string;
    body: string;
};

export type HttpCredentialsInput = {
    kind: 'none' | 'basic' | 'bearer';
    username: string;
    password: string;
    bearer_token: string;
};

const config = defineModel<HttpOptionsConfig>('config', { required: true });
const credentials = defineModel<HttpCredentialsInput>('credentials', {
    required: true,
});

const props = defineProps<{
    errors: Partial<Record<string, string>>;
    /** Credentials already stored server-side (never sent back in clear). */
    storedAuth: { kind: 'basic' | 'bearer'; username: string | null } | null;
}>();

const select = 'h-10 w-full rounded-md border bg-transparent px-3 text-sm';
const textarea =
    'w-full rounded-md border bg-transparent px-3 py-2 font-mono text-xs';
const methods = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];
const hasBody = computed(() => !['GET', 'HEAD'].includes(config.value.method));

const inUse = computed(
    () =>
        config.value.method !== 'GET' ||
        config.value.expected_status !== '' ||
        config.value.follow_redirects ||
        !config.value.verify_tls ||
        config.value.keyword !== '' ||
        config.value.json_path !== '' ||
        config.value.headers_text.trim() !== '' ||
        credentials.value.kind !== 'none',
);
const open = ref(inUse.value);

const secretPlaceholder = computed(() =>
    props.storedAuth?.kind === credentials.value.kind
        ? t('•••••• (saved, leave blank to keep)')
        : '',
);
</script>

<template>
    <details
        class="rounded-md border border-border/70 p-3 sm:col-span-2"
        :open="open"
        @toggle="open = ($event.target as HTMLDetailsElement).open"
    >
        <summary class="cursor-pointer text-sm font-medium">
            {{ t('Advanced request options') }}
            <span v-if="inUse" class="ml-2 chip">{{ t('in use') }}</span>
        </summary>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div class="field-stack">
                <Label for="http-method">{{ t('Method') }}</Label>
                <select
                    id="http-method"
                    v-model="config.method"
                    :class="select"
                >
                    <option v-for="m in methods" :key="m" :value="m">
                        {{ m }}
                    </option>
                </select>
            </div>
            <div class="field-stack">
                <Label for="http-status">{{ t('Expected HTTP code') }}</Label>
                <Input
                    id="http-status"
                    v-model.number="config.expected_status"
                    type="number"
                    min="100"
                    max="599"
                    :placeholder="t('Any code below 400')"
                />
                <InputError :message="errors['config.expected_status']" />
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="config.follow_redirects"
                    type="checkbox"
                    class="size-4 accent-primary"
                />
                {{ t('Follow redirects') }}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="config.verify_tls"
                    type="checkbox"
                    class="size-4 accent-primary"
                />
                {{ t('Verify the TLS certificate') }}
            </label>

            <div class="field-stack">
                <Label for="http-keyword">{{ t('Keyword in the page') }}</Label>
                <Input
                    id="http-keyword"
                    v-model="config.keyword"
                    :placeholder="t('Optional')"
                />
                <InputError :message="errors['config.keyword']" />
            </div>
            <div class="field-stack">
                <Label for="http-keyword-mode">{{ t('The page must') }}</Label>
                <select
                    id="http-keyword-mode"
                    v-model="config.keyword_mode"
                    :class="select"
                    :disabled="config.keyword === ''"
                >
                    <option value="present">
                        {{ t('contain this keyword') }}
                    </option>
                    <option value="absent">
                        {{ t('not contain this keyword') }}
                    </option>
                </select>
            </div>

            <div class="field-stack">
                <Label for="http-json-path">{{ t('JSON field') }}</Label>
                <Input
                    id="http-json-path"
                    v-model="config.json_path"
                    placeholder="status · data.0.healthy"
                    autocomplete="off"
                    spellcheck="false"
                />
                <InputError :message="errors['config.json_path']" />
            </div>
            <div class="field-stack">
                <Label for="http-json-expected">{{
                    t('Expected value')
                }}</Label>
                <Input
                    id="http-json-expected"
                    v-model="config.json_expected"
                    :placeholder="t('Empty = the field just has to exist')"
                    :disabled="config.json_path === ''"
                />
            </div>

            <div class="field-stack sm:col-span-2">
                <Label for="http-headers">{{ t('Headers') }}</Label>
                <textarea
                    id="http-headers"
                    v-model="config.headers_text"
                    rows="3"
                    :class="textarea"
                    placeholder="X-Env: prod"
                    spellcheck="false"
                />
                <p class="text-xs text-muted-foreground">
                    {{ t('One per line, as Name: value.') }}
                </p>
                <InputError :message="errors['config.headers']" />
            </div>

            <div v-if="hasBody" class="field-stack sm:col-span-2">
                <Label for="http-body">{{ t('Request body') }}</Label>
                <textarea
                    id="http-body"
                    v-model="config.body"
                    rows="4"
                    :class="textarea"
                    placeholder='{"ping": true}'
                    spellcheck="false"
                />
                <InputError :message="errors['config.body']" />
            </div>

            <div class="field-stack">
                <Label for="http-auth">{{ t('Authentication') }}</Label>
                <select
                    id="http-auth"
                    v-model="credentials.kind"
                    :class="select"
                >
                    <option value="none">{{ t('None') }}</option>
                    <option value="basic">
                        {{ t('Username and password') }}
                    </option>
                    <option value="bearer">{{ t('Bearer token') }}</option>
                </select>
            </div>
            <template v-if="credentials.kind === 'basic'">
                <div class="field-stack">
                    <Label for="http-user">{{ t('Username') }}</Label>
                    <Input
                        id="http-user"
                        v-model="credentials.username"
                        autocomplete="off"
                    />
                </div>
                <div class="field-stack sm:col-start-2">
                    <Label for="http-pass">{{ t('Password') }}</Label>
                    <Input
                        id="http-pass"
                        v-model="credentials.password"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="secretPlaceholder"
                    />
                </div>
            </template>
            <div v-else-if="credentials.kind === 'bearer'" class="field-stack">
                <Label for="http-token">{{ t('Token') }}</Label>
                <Input
                    id="http-token"
                    v-model="credentials.bearer_token"
                    type="password"
                    autocomplete="off"
                    :placeholder="secretPlaceholder"
                />
            </div>
            <p
                v-if="credentials.kind !== 'none'"
                class="text-xs text-muted-foreground sm:col-span-2"
            >
                {{ t('Secrets are stored encrypted and never shown again.') }}
            </p>
        </div>
    </details>
</template>
