import { t } from '@/i18n'
import { intlLocale } from '@/i18n/locale'
// import pako from 'pako'

export function formatScore(score) {
  return Number(score).toLocaleString(intlLocale()).replaceAll(/\u202f/g, ' ')
}

export function formatTime(seconds) {
  if (isNaN(seconds) || seconds < 0) {
    return '??:??'
  }

  const h = Math.floor(seconds / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const s = seconds % 60

  if (h > 0) {
    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
  }

  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
}

// a duration in minutes: "23 h 50", "12 h", "45 min"
export function formatMinutes(minutes) {
  const h = Math.floor(minutes / 60)
  const m = minutes % 60
  if (h === 0) {
    return t('duration.minutes', { minutes: m })
  }
  return m ? t('duration.hours_minutes', { hours: h, minutes: String(m).padStart(2, '0') }) : t('duration.hours', { hours: h })
}

// a translated text that names a player ({ display_name, skin }, or a string), made out of a template: its parts, for
// components/TextWithNames.vue to show the name with its skin. translate: gives the text from what stands for the name
// (a character of the private use area, in no text)
const NAME = '\uE000'
export function textWithName(player, translate) {
  const [before, ...after] = translate(NAME).split(NAME)
  return [before, player, after.join('')]
}

export function updateAtMidnight() {
  return new Promise((resolve) => {
    const now = dayjs().utc()
    const tomorrow = now.add(1, 'day').startOf('day')
    const msUntilMidnight = tomorrow.diff(now, 'millisecond') + 1000 // add 1 second to be sure we are past midnight

    setTimeout(resolve, msUntilMidnight)
  })
}

// export function decodeReplay(replay) {
//   // const decoded = atob(replay)
//   const decompressed = pako.inflate(Uint8Array.fromBase64(replay))
//   return decompressed
//   // return JSON.parse(decompressed)
// }
