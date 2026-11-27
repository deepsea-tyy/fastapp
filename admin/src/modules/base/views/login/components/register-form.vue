<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import Message from 'vue-m-message'
import useUserStore from '@/store/modules/useUserStore.ts'
import { loginInputClass, useLoginEmailForm } from '../useLoginEmailForm.ts'

const { t } = useI18n()
const userStore = useUserStore()
const isFormSubmit = ref(false)

const {
  form,
  sending,
  countdown,
  validateField,
  validateForm,
  handleSendCode,
} = useLoginEmailForm(t, 'register')

async function submit() {
  if (isFormSubmit.value || !validateForm()) return
  isFormSubmit.value = true
  try {
    await userStore.registerAndEnter({
      email: form.email.trim(),
      vcode: form.vcode.trim(),
      password: form.password,
    })
  }
  catch (e: any) {
    if (e?.message && !e?._errorHandled)
      Message.error(e.message)
  }
  finally {
    isFormSubmit.value = false
  }
}
</script>

<template>
  <form class="mine-login-form" @submit.prevent="submit">
    <div class="mine-login-form-item">
      <div class="mine-login-form-item-title">
        {{ t('loginForm.emailLabel') }}
      </div>
      <m-input
        v-model="form.email"
        :class="loginInputClass"
        name="email"
        :placeholder="t('loginForm.emailPlaceholder')"
        @blur="validateField"
      />
    </div>
    <div class="mine-login-form-item">
      <div class="mine-login-form-item-title">
        {{ t('loginForm.emailCodeLabel') }}
      </div>
      <div class="mine-login-vcode-field">
        <m-input
          v-model="form.vcode"
          :class="loginInputClass"
          name="vcode"
          :placeholder="t('loginForm.vcodePlaceholder')"
          @blur="validateField"
        />
        <m-button
          type="button"
          class="mine-login-send-code"
          :disabled="sending || countdown > 0"
          @click.prevent="handleSendCode"
        >
          {{ countdown > 0 ? `${countdown}s` : t('loginForm.sendCode') }}
        </m-button>
      </div>
    </div>
    <div class="mine-login-form-item">
      <div class="mine-login-form-item-title">
        {{ t('loginForm.passwordLabel') }}
      </div>
      <m-input
        v-model="form.password"
        :class="loginInputClass"
        name="password"
        type="password"
        :placeholder="t('loginForm.passwordPlaceholder')"
        @blur="validateField"
      />
    </div>
    <div class="mine-login-form-item mt-2">
      <m-button
        type="submit"
        class="mine-login-submit"
        :class="isFormSubmit ? 'loading' : ''"
      >
        <ma-svg-icon
          :name="isFormSubmit ? 'svg-spinners:ring-resize' : 'formkit:submit'"
        />
        {{ t('loginForm.registerButton') }}
      </m-button>
    </div>
    <div class="mine-login-form-links">
      <RouterLink :to="{ name: 'login' }">
        {{ t('loginForm.backToLogin') }}
      </RouterLink>
    </div>
  </form>
</template>