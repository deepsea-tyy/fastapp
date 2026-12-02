
<script setup lang="ts">
import Message from 'vue-m-message'
import { useI18n } from 'vue-i18n'
import useUserStore from '@/store/modules/useUserStore.ts'
import useHttp from '@/hooks/auto-imports/useHttp.ts'
import type { ResponseStruct } from '#/global'
import { loginInputClass } from '../useLoginEmailForm.ts'

const { t } = useI18n()
const isProduction: boolean = import.meta.env.MODE === 'production'
// 验证码开关：手动与后端 Login_ADMIN_CAPTCHA 对齐（Vite 仅暴露 VITE_ 前缀变量）
const captchaEnabled: boolean = String(import.meta.env.VITE_LOGIN_ADMIN_CAPTCHA ?? '').toLowerCase() == 'true' || String(import.meta.env.VITE_LOGIN_ADMIN_CAPTCHA ?? '').toLowerCase() == '1'
const userStore = useUserStore()
const isFormSubmit = ref(false)
const needGoogle2fa = ref(false)
const captchaImage = ref('')
const google2faInputRef = ref<{ el: HTMLInputElement } | null>(null)

const form = reactive<{
  username: string
  password: string
  vcode: string
  google2fa_code: string
}>({
  username: isProduction ? '' : 'admin',
  password: isProduction ? '' : '123456',
  vcode: '',
  google2fa_code: '',
})

async function getCaptcha() {
  const res: ResponseStruct<{ code: string; image: string }> = await useHttp().get(
    `/admin/passport/captcha?t=${Date.now()}`
  )
  form.vcode = ''
  captchaImage.value = res.data.image
}

function validateField(event: Event) {
  const dom = event?.target as HTMLInputElement
  const isEmpty = !form[dom.name as keyof typeof form]?.trim()
  dom.classList.toggle('!ring-red-5', isEmpty)
}

function validateForm(): boolean {
  const requiredFields = ['username', 'password']

  if (captchaEnabled) {
    requiredFields.push('vcode')
  }
  if (needGoogle2fa.value) {
    requiredFields.push('google2fa_code')
  }

  for (const key of requiredFields) {
    if (!form[key as keyof typeof form]?.trim()) {
      Message.error(t(`loginForm.${key}Placeholder`))
      return false
    }
  }
  return true
}

function buildSubmitData() {
  const data: any = {
    username: form.username,
    password: form.password,
  }

  if (captchaEnabled) {
    data.code = form.vcode
  }
  if (needGoogle2fa.value) {
    data.google2fa_code = form.google2fa_code
  }
  return data
}

async function handleLoginSuccess(userData: any) {
  if (userData?.verify_again) {
    if (userData.verify_again == 'google2fa_code' && !needGoogle2fa.value) {
      needGoogle2fa.value = true
      form.google2fa_code = ''
      if (captchaEnabled)
        getCaptcha()
      nextTick(() => google2faInputRef.value?.el?.focus())
    }
    return
  }

  needGoogle2fa.value = false
  form.google2fa_code = ''
  if (captchaEnabled) getCaptcha()
}

function handleLoginError() {
  if (needGoogle2fa.value) {
    form.google2fa_code = ''
  }
  // 登录失败后刷新验证码
  if (captchaEnabled) {
    getCaptcha()
  }
}

async function submit() {
  if (isFormSubmit.value || !validateForm())
    return

  isFormSubmit.value = true
  try {
    const userData = await userStore.login(buildSubmitData())
    await handleLoginSuccess(userData)
  }
  catch {
    handleLoginError()
  }
  finally {
    isFormSubmit.value = false
  }
}

onMounted(() => {
  if (captchaEnabled) {
    getCaptcha()
  }
})

</script>

<template>
  <form class="mine-login-form" @submit.prevent="submit">
    <div class="mine-login-form-item">
      <div class="mine-login-form-item-title">
        {{ t('loginForm.usernameLabel') }}
      </div>
      <m-input
        v-model="form.username"
        :class="loginInputClass"
        name="username"
        :placeholder="t('loginForm.usernamePlaceholder')"
        @blur="validateField"
      />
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
    <div v-if="captchaEnabled" class="mine-login-form-item">
      <div class="mine-login-form-item-title">
        {{ t('loginForm.codeLabel') }}
      </div>
      <m-input
        v-model="form.vcode"
        :class="loginInputClass"
        name="vcode"
        :placeholder="t('loginForm.codePlaceholder')"
        @blur="validateField"
      >
        <template #suffix>
          <div class="ml-0.5 w-30 flex items-center justify-center text-sm">
            <img
              :src="captchaImage"
              alt="验证码"
              class="h-9 w-30 rounded cursor-pointer"
              @click="getCaptcha"
            />
          </div>
        </template>
      </m-input>
    </div>
    <div v-if="needGoogle2fa" class="mine-login-form-item">
      <div class="mine-login-form-item-title">
        {{ t('loginForm.google2faLabel') }}
      </div>
      <m-input
        ref="google2faInputRef"
        v-model="form.google2fa_code"
        :class="loginInputClass"
        name="google2fa_code"
        :placeholder="t('loginForm.google2fa_codePlaceholder')"
        :disabled="isFormSubmit"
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
        {{ t('loginForm.loginButton') }}
      </m-button>
    </div>
    <div class="mine-login-form-links">
      <RouterLink :to="{ name: 'register' }">
        {{ t('loginForm.registerLink') }}
      </RouterLink>
      <RouterLink :to="{ name: 'forgotPassword' }">
        {{ t('loginForm.forgotLink') }}
      </RouterLink>
    </div>
  </form>
</template>
