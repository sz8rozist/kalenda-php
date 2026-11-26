import { ApiError } from '@/lib/api'
import { reactive, ref } from 'vue'

/**
 * Űrlap-állapot a szerver 422-es mezőhibáinak megjelenítéséhez ({message, errors: {mező: [üzenet]}}).
 * A mezőnevek snake_case-ek (mint a JSON-ban), ezért az űrlap-értékek is azok.
 */
export function useForm<T extends Record<string, unknown>>(initial: T) {
  const values = reactive({ ...initial }) as T
  const errors = ref<Record<string, string[]>>({})
  const message = ref('')
  const busy = ref(false)

  function error(field: string): string | undefined {
    return errors.value[field]?.[0]
  }

  /** Lefuttatja a küldést; ApiError esetén a hibákat a mezőkhöz, az általános üzenetet a `message`-be teszi. Igaz, ha sikerült. */
  async function submit(action: () => Promise<void>): Promise<boolean> {
    busy.value = true
    errors.value = {}
    message.value = ''
    try {
      await action()
      return true
    } catch (e) {
      if (!(e instanceof ApiError)) throw e
      errors.value = e.errors
      message.value = Object.keys(e.errors).length ? '' : e.message
      return false
    } finally {
      busy.value = false
    }
  }

  return { values, errors, message, busy, error, submit }
}
