import Message from 'vue-m-message'
import type { ComposerTranslation } from 'vue-i18n'
import * as AccountApi from '~/base/api/account.ts'
import type { AccountScene } from '~/base/api/account.ts'

export const loginInputClass
  = '!bg-white !text-black !ring-gray-2 !focus-ring-[rgb(var(--ui-primary))] !placeholder-stone-4'

export function useLoginEmailForm(t: ComposerTranslation, scene: AccountScene) {
  const form = reactive({
    email: '',
    vcode: '',
    password: '',
  })

  const sending = ref(false)
  const countdown = ref(0)
  let timer: ReturnType<typeof setInterval> | null = null

  function validateField(event: Event) {
    const dom = event?.target as HTMLInputElement
    const isEmpty = !form[dom.name as keyof typeof form]?.trim()
    dom.classList.toggle('!ring-red-5', isEmpty)
  }

  function validateForm(): boolean {
    for (const key of ['email', 'vcode', 'password'] as const) {
      if (!form[key]?.trim()) {
        Message.error(t(`loginForm.${key}Placeholder`))
        return false
      }
    }
    return true
  }

  function startCountdown() {
    countdown.value = 60
    if (timer) clearInterval(timer)
    timer = setInterval(() => {
      countdown.value -= 1
      if (countdown.value <= 0 && timer) {
        clearInterval(timer)
        timer = null
      }
    }, 1000)
  }

  async function handleSendCode() {
    if (sending.value || countdown.value > 0) return
    if (!form.email?.trim()) {
      Message.error(t('loginForm.emailPlaceholder'))
      return
    }
    sending.value = true
    try {
      const res = await AccountApi.sendCode(form.email.trim(), scene)
      if (res.code != 200) {
        Message.error(res.message)
        return
      }
      Message.success(res.message)
      startCountdown()
    }
    catch {
      //
    }
    finally {
      sending.value = false
    }
  }

  onUnmounted(() => {
    if (timer) clearInterval(timer)
  })

  return {
    form,
    sending,
    countdown,
    validateField,
    validateForm,
    handleSendCode,
  }
}