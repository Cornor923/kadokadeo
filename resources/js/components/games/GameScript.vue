<script setup>
import { t } from '@/i18n'

const props = defineProps({
  game: { type: Object, required: true },
  args: { type: Object, default: () => ({}) },
  canvasStyle: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['mounted'])

const canvas = ref(null)
const { mount, destroy, invalidate, crash, webglUnsupported, getInstance } = useGame(() => props.game)
const toastStore = useToastStore()
const showTechnicalDetails = ref(false)
const copyFeedback = ref('')

const technicalDetails = computed(() => {
  if (!crash.value) {
    return ''
  }

  const details = [
    'KadoKadeo runtime crash',
    `message: ${crash.value.message ?? 'Unknown error'}`,
    `state: ${crash.value.runState ?? 'unknown'}`,
    `score: ${crash.value.score ?? 'n/a'}`,
    `timestamp: ${crash.value.timestamp ?? new Date().toISOString()}`,
    '',
    'stack:',
    crash.value.stack ?? '(no stack trace available)',
  ]

  return details.join('\n')
})

watch(crash, (value) => {
  if (value) {
    showTechnicalDetails.value = false
  }
  copyFeedback.value = ''
})

async function copyTechnicalDetails() {
  const text = technicalDetails.value
  if (!text) {
    return
  }

  try {
    if (navigator?.clipboard?.writeText) {
      await navigator.clipboard.writeText(text)
      copyFeedback.value = t('games.crash_copied')
      return
    }
  } catch {
    copyFeedback.value = t('games.crash_copy_failed')
  }
}

// « Changer de partie » : la run commencée est remplacée par une nouvelle (KadoKadeoManager.changeRun). Confirmée par
// un second clic (ou Maj+R) dans les CONFIRM_MS : le jeu n'est jamais bloqué. Possible seulement quand le jeu le dit
// (contrat affiché ou partie en cours, hors replay et partie du jour)
const CHANGE_RUN_SHORTCUT = t('games.change_run_shortcut')
const CONFIRM_MS = 3000
const canChangeRun = ref(false)
const confirmingChangeRun = ref(false)
const changeRunError = ref('')
let confirmTimer = null

function stopConfirming() {
  confirmingChangeRun.value = false
  clearTimeout(confirmTimer)
  confirmTimer = null
}

function onRunState(event) {
  canChangeRun.value = !!event.detail?.canChangeRun
  if (canChangeRun.value) {
    changeRunError.value = ''
  } else {
    stopConfirming()
  }
}

function onRunChangeFailed(event) {
  changeRunError.value = event.detail?.message || t('games.change_run_failed')
}

function askChangeRun() {
  const instance = getInstance()
  if (!canChangeRun.value || !instance) {
    return
  }

  if (!confirmingChangeRun.value) {
    confirmingChangeRun.value = true
    confirmTimer = setTimeout(stopConfirming, CONFIRM_MS)
    return
  }

  stopConfirming()
  changeRunError.value = ''
  instance.changeRun()
}

function isTyping(target) {
  return target instanceof HTMLElement
    && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))
}

function onKeyDown(event) {
  if (event.code !== 'KeyR' || !event.shiftKey || event.ctrlKey || event.metaKey || event.altKey || event.repeat) {
    return
  }
  if (isTyping(event.target) || !canChangeRun.value) {
    return
  }
  event.preventDefault()
  askChangeRun()
}

// the replay page follows the replay (useReplayClock)
defineExpose({ getInstance, canChangeRun, confirmingChangeRun, changeRunError, askChangeRun, CHANGE_RUN_SHORTCUT })

// iOS Safari : sans ça, des taps répétés sur le canvas déclenchent la loupe, la sélection
// et le menu « Copier / Partager / Rechercher ». Le jeu lit les Pointer Events, qui sont
// émis avant les Touch Events et ne sont pas affectés par preventDefault.
function blockNativeGesture(event) {
  if (event.cancelable) {
    event.preventDefault()
  }
}

async function mountGame() {
  await mount(canvas.value, {
    ...props.args,
    canvasWidth: props.game.is_arkadeo ? 600 : 600,
    // an Arkadeo game: its 600 x 460 area and the bar of KadoKadeo under it (40)
    canvasHeight: props.game.is_arkadeo ? 500 : 640,
    // seed:'123',
    // replayData: '',
  })
}

onMounted(async() => {
  document.documentElement.classList.add('kado-game-mounted')
  window.evts.addEventListener('runState', onRunState)
  window.evts.addEventListener('runChangeFailed', onRunChangeFailed)
  window.addEventListener('keydown', onKeyDown)
  await mountGame()
  emit('mounted')
})

onBeforeUnmount(() => {
  document.documentElement.classList.remove('kado-game-mounted')
  window.evts.removeEventListener('runState', onRunState)
  window.evts.removeEventListener('runChangeFailed', onRunChangeFailed)
  window.removeEventListener('keydown', onKeyDown)
  stopConfirming()
  invalidate()
  destroy()
  // (the page left during a run: its toasts)
  toastStore.release()
})
</script>

<template>
  <div class="relative w-full">
    <KadoNotice v-if="webglUnsupported" variant="error" class="absolute top-2 right-2 left-2 z-20">
      <div class="text-xs">
        <p class="mx-2.5 my-4 font-bold text-kado-pink-400">{{ $t('games.webgl_unsupported_title') }}</p>
        <p class="mx-2.5 my-4">{{ $t('games.webgl_unsupported_text') }}</p>
      </div>
    </KadoNotice>
    <KadoNotice v-if="crash" variant="error" class="absolute top-2 right-2 left-2 z-20">
      <div class="text-xs">
        <p class="mx-2.5 my-4 font-bold text-kado-pink-400">{{ $t('games.crash_title') }}</p>
        <p class="mx-2.5 my-4 font-bold text-kado-pink-400">{{ $t('games.crash_text') }}</p>
        <div class="mt-2 flex flex-wrap gap-2">
          <button
            type="button"
            class="cursor-pointer border border-kado-pink-400 bg-white px-2.5 py-1.5 text-xs leading-none font-bold text-kado-pink-600"
            @click="showTechnicalDetails = !showTechnicalDetails"
          >
            {{ showTechnicalDetails ? $t('games.crash_hide_details') : $t('games.crash_show_details') }}
          </button>
          <button
            type="button"
            class="cursor-pointer border border-kado-pink-400 bg-white px-2.5 py-1.5 text-xs leading-none font-bold text-kado-pink-600"
            @click="copyTechnicalDetails"
          >
            {{ $t('games.crash_copy') }}
          </button>
          <div v-if="copyFeedback">{{ copyFeedback }}</div>
          <button
            type="button"
            class="cursor-pointer border border-kado-pink-400 bg-white px-2.5 py-1.5 text-xs leading-none font-bold text-kado-pink-600"
            @click="crash = null"
          >
            {{ $t('games.crash_close') }}
          </button>
        </div>
        <textarea
          v-if="showTechnicalDetails"
          class="mt-2.5 max-h-[280px] min-h-[140px] w-full resize-y font-mono text-xs"
          readonly
          :value="technicalDetails"
        />
      </div>
    </KadoNotice>
    <!-- the parent of the canvas only: the touch controls (kado.TouchControlsOverlay) put their canvas in it, over the game,
         and the gestures they receive are blocked here too -->
    <div
      class="relative"
      @touchstart="blockNativeGesture"
      @touchend="blockNativeGesture"
      @dblclick="blockNativeGesture"
      @contextmenu="blockNativeGesture"
      @selectstart="blockNativeGesture"
      @dragstart="blockNativeGesture"
      @gesturestart="blockNativeGesture"
    >
      <canvas
        ref="canvas"
        :width="game.is_arkadeo ? 600 : 900"
        :height="game.is_arkadeo ? 500 : 960"
        class="w-full touch-none select-none [-webkit-tap-highlight-color:transparent] [-webkit-touch-callout:none]"
        :style="props.canvasStyle"
      >
        <p>
          {{ $t('games.no_canvas') }}
        </p>
      </canvas>
    </div>
  </div>
</template>
