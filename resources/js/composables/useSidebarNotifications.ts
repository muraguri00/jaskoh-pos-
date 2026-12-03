import { computed, onMounted, onUnmounted, ref, toValue, watch, type MaybeRefOrGetter } from 'vue';

type NotificationCounts = Record<string, number>;

const notificationCounts = ref<NotificationCounts>({});
let notificationPoll: ReturnType<typeof setInterval> | undefined;
let activeConsumers = 0;
let hasLoggedNotificationError = false;
const notificationEnabled = ref(true);

const refreshNotificationCounts = async (enabled: boolean) => {
    if (!enabled || document.visibilityState === 'hidden') {
        if (!enabled) notificationCounts.value = {};
        return;
    }

    try {
        const response = await fetch('/sidebar-notifications', {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Sidebar notification request failed with status ${response.status}`);
        }

        const result: { counts?: NotificationCounts } = await response.json();
        if (!result.counts || typeof result.counts !== 'object') {
            throw new Error('Sidebar notification response did not include counts');
        }

        notificationCounts.value = result.counts;
        hasLoggedNotificationError = false;
    } catch (error) {
        if (!hasLoggedNotificationError) {
            console.error('Unable to refresh sidebar notification counts.', error);
            hasLoggedNotificationError = true;
        }
    }
};

const refreshWhenVisible = () => {
    if (document.visibilityState === 'visible') void refreshNotificationCounts(notificationEnabled.value);
};

export const useSidebarNotifications = (enabled: MaybeRefOrGetter<boolean>) => {
    const isEnabled = computed(() => toValue(enabled));
    notificationEnabled.value = isEnabled.value;

    onMounted(() => {
        activeConsumers++;
        if (activeConsumers !== 1) return;

        void refreshNotificationCounts(notificationEnabled.value);
        notificationPoll = setInterval(() => void refreshNotificationCounts(notificationEnabled.value), 10_000);
        document.addEventListener('visibilitychange', refreshWhenVisible);
    });

    onUnmounted(() => {
        activeConsumers--;
        if (activeConsumers > 0) return;

        activeConsumers = 0;
        if (notificationPoll) clearInterval(notificationPoll);
        notificationPoll = undefined;
        document.removeEventListener('visibilitychange', refreshWhenVisible);
    });

    watch(isEnabled, (enabled) => {
        notificationEnabled.value = enabled;
        if (!enabled) {
            notificationCounts.value = {};
            return;
        }

        if (activeConsumers > 0) void refreshNotificationCounts(enabled);
    });

    return { notificationCounts };
};
