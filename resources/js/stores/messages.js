import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { textWithName } from '@/composables/helpers'
import { useApi } from '@/composables/useApi'
import { CLAN_CHANGING_NOTIFICATIONS, notificationLink, notificationText } from '@/composables/useNotifications'
import { onRealtimeReconnect, refetchSoon, useChannel, usePolling, userChannel } from '@/composables/useRealtime'
import { t } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { useClanStore } from '@/stores/clan'
import { useToastStore } from '@/stores/toast'

// what the player has not read: his private messages and his notifications, shown by the mail of the Kalendrier. Sent
// by the server as they change (App\Events\MessageReceived, NotificationReceived, UnreadCountsChanged); polled every
// minute only without the realtime
export const useMessagesStore = defineStore('messages', () => {
  const unread = ref(0)
  const notificationsUnread = ref(0)
  const total = computed(() => unread.value + notificationsUnread.value)
  let watching = false

  const authStore = useAuthStore()
  const toastStore = useToastStore()
  const { get } = useApi()

  const setCounts = (counts) => {
    if (counts) {
      unread.value = counts.messages
      notificationsUnread.value = counts.notifications
    }
  }

  const reload = () => {
    if (!authStore.isAuthenticated) {
      return Promise.resolve()
    }
    return get('/notifications/unread').then((response) => setCounts(response.data.data)).catch(() => {})
  }

  useChannel(() => userChannel(authStore.user?.id), {
    'message.received': (e) => {
      setCounts(e.unread)
      toastStore.show({
        title: t('messages.new_message_toast'),
        text: textWithName(e.message.sender ?? t('common.site_name'), (sender) => t('messages.new_message_text', { sender, subject: e.message.subject })),
        icon: '/assets/img/gfx/icons/newMail.gif',
        to: { name: 'messages.show', params: { id: e.message.id } },
      })
    },
    'notification.received': (e) => {
      setCounts(e.unread)
      toastStore.show({ title: t('notifications.toast_title'), text: notificationText(e.notification), to: notificationLink(e.notification) ?? { name: 'messages.notifications' } })
      // his application answered, or the admin changed his clan: the menus show his clan, or no longer his application
      if (CLAN_CHANGING_NOTIFICATIONS.includes(e.notification.type)) {
        useClanStore().reload()
      }
    },
    unread: (e) => setCounts(e.unread),
  })
  // a message of the site to everyone: not all the players at the same moment
  useChannel('site', { 'messages.refresh': refetchSoon(reload, { delay: 0, jitter: 10000 }) }, { isPrivate: false })
  onRealtimeReconnect(reload)
  usePolling(() => watching && reload(), 60000, { channel: () => userChannel(authStore.user?.id) })

  const watchUnread = () => {
    if (!watching) {
      watching = true
      reload()
    }
  }

  return {
    unread,
    notificationsUnread,
    total,
    reload,
    setCounts,
    watchUnread,
  }
})
