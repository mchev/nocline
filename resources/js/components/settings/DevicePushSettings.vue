<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { BellRing } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import PushSubscriptionController from '@/actions/App/Modules/Alertes/Http/Controllers/PushSubscriptionController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { currentSubscription, pushSupport, subscribe } from '@/lib/webPush';

const props = defineProps<{
    publicKey: string;
    devices: number;
    /** null: no channel yet (created on first opt-in); false: switched off by an admin. */
    channelEnabled: boolean | null;
}>();

const support = ref(pushSupport());
const endpoint = ref<string | null>(null);
const busy = ref(false);
const error = ref<string | null>(null);

onMounted(async () => {
    endpoint.value = (await currentSubscription())?.endpoint ?? null;
});

async function turnOn() {
    busy.value = true;
    error.value = null;

    try {
        const payload = await subscribe(props.publicKey);
        endpoint.value = payload.endpoint;
        router.post(PushSubscriptionController.store.url(), payload, {
            preserveScroll: true,
        });
    } catch (e) {
        error.value =
            e instanceof Error && e.message === 'denied'
                ? t(
                      'Notifications are blocked for this site. Allow them in the browser settings, then try again.',
                  )
                : t('This browser could not turn on notifications.');
    } finally {
        busy.value = false;
    }
}

async function turnOff() {
    busy.value = true;

    try {
        const subscription = await currentSubscription();

        if (subscription) {
            router.delete(PushSubscriptionController.destroy.url(), {
                data: { endpoint: subscription.endpoint },
                preserveScroll: true,
            });
            await subscription.unsubscribe();
        }

        endpoint.value = null;
    } finally {
        busy.value = false;
    }
}

function sendTest() {
    router.post(
        PushSubscriptionController.test.url(),
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <section class="flex flex-col gap-4" aria-labelledby="device-push-heading">
        <Heading
            id="device-push-heading"
            variant="small"
            :title="t('Notifications on this device')"
            :description="
                t(
                    'Get incident alerts on this phone or computer, even when Nocline is closed.',
                )
            "
        />

        <div class="form-panel gap-3">
            <p
                v-if="support === 'needs-install'"
                class="text-sm text-muted-foreground"
            >
                {{
                    t(
                        'On iPhone and iPad: tap Share → “Add to Home Screen”, open Nocline from the Home Screen, then come back here.',
                    )
                }}
            </p>
            <p
                v-else-if="support === 'insecure'"
                class="text-sm text-muted-foreground"
            >
                {{ t('Notifications need the hub to be served over HTTPS.') }}
            </p>
            <p
                v-else-if="support === 'unsupported'"
                class="text-sm text-muted-foreground"
            >
                {{ t('This browser does not support notifications.') }}
            </p>
            <template v-else>
                <p class="flex items-center gap-2 text-sm">
                    <BellRing
                        class="size-4"
                        :class="
                            endpoint ? 'text-success' : 'text-muted-foreground'
                        "
                        aria-hidden="true"
                    />
                    {{
                        endpoint
                            ? t('On for this device.')
                            : t('Off for this device.')
                    }}
                    <span v-if="devices" class="text-muted-foreground">
                        ·
                        {{
                            t(':count device(s) on your account', {
                                count: devices,
                            })
                        }}
                    </span>
                </p>
                <p
                    v-if="channelEnabled === false"
                    class="text-sm text-warning"
                    role="status"
                >
                    {{
                        t(
                            'Device notifications are paused by an administrator (Alerts page).',
                        )
                    }}
                </p>
                <p v-if="error" class="text-sm text-danger" role="alert">
                    {{ error }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="!endpoint"
                        type="button"
                        :disabled="busy"
                        @click="turnOn"
                    >
                        {{ t('Turn on notifications') }}
                    </Button>
                    <template v-else>
                        <Button
                            type="button"
                            variant="secondary"
                            @click="sendTest"
                        >
                            {{ t('Send a test') }}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            :disabled="busy"
                            @click="turnOff"
                        >
                            {{ t('Turn off') }}
                        </Button>
                    </template>
                </div>
            </template>
        </div>
    </section>
</template>
