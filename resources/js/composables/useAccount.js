import { useApi } from './useApi'

// the account of the player: the themes of the site (App\Http\Controllers\Api\ThemeController) and the skins of their name
// (App\Http\Controllers\Api\SkinController), bought with Kado points, and their preferences (App\Enums\UserPreference)
export function useAccount() {
  const { isLoading, error, get, post, put } = useApi()

  return {
    isLoading,
    error,
    fetchThemes: () => get('/themes').then((response) => response.data.data),
    buyTheme: (key) => post(`/themes/${key}/buy`),
    chooseTheme: (key) => put('/user/theme', { theme: key }),
    fetchSkins: () => get('/skins').then((response) => response.data.data),
    // price: the one the player accepted
    buySkin: (key, price) => post(`/skins/${key}/buy`, { price }),
    // null: none
    chooseSkin: (key) => put('/user/skin', { skin: key }),
    // their preferences after
    saveLocale: (locale) => put('/user/locale', { locale }),
    savePreferences: (preferences) => put('/user/preferences', preferences).then((response) => response.data.data),
  }
}
