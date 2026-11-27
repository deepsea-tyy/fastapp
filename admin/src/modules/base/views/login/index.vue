<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import './style.scss'
import LoginForm from './components/login-form.vue'
import RegisterForm from './components/register-form.vue'
import ForgotForm from './components/forgot-form.vue'
import Logo from './components/logo.vue'
import CopyRight from './components/copyright.vue'

defineOptions({ name: 'Login' })

const PARTICLE_COUNT = 50

const userStore = useUserStore()
const route = useRoute()
const { locale, t } = useI18n()

const locales = computed(() => {
  const rawLocales = userStore.getLocales()
  return rawLocales.map((item: any) => {
    return {
      ...item,
      label: t(`language.${item.value}`) || item.label,
    }
  })
})

const currentLanguage = computed({
  get: () => locale.value,
  set: (value: string) => {
    changeLanguage(value)
  }
})

function changeLanguage(langValue: string) {
  userStore.setLanguage(langValue)
  locale.value = langValue
}

const formTitle = computed(() => {
  if (route.name == 'register') return t('loginForm.registerTitle')
  if (route.name == 'forgotPassword') return t('loginForm.forgotTitle')
  return t('loginForm.welcomeBack')
})

const formComponent = computed(() => {
  if (route.name == 'register') return RegisterForm
  if (route.name == 'forgotPassword') return ForgotForm
  return LoginForm
})

const particleStyles = ref<Array<Record<string, string>>>([])

onMounted(() => {
  particleStyles.value = Array.from({ length: PARTICLE_COUNT }, () => {
    const size = Math.random() * 4 + 2
    const duration = Math.random() * 20 + 10
    const delay = Math.random() * 5
    const x = Math.random() * 100
    const y = Math.random() * 100

    return {
      width: `${size}px`,
      height: `${size}px`,
      left: `${x}%`,
      top: `${y}%`,
      animationDuration: `${duration}s`,
      animationDelay: `${delay}s`,
    }
  })
})
</script>

<template>
  <div class="login-container">
    <div class="particles-background">
      <div
        v-for="(style, index) in particleStyles"
        :key="index"
        class="particle"
        :style="style"
      ></div>
    </div>

    <div class="grid-background"></div>

    <div class="login-content">
      <div class="login-content-main">
        <div class="logo-section">
          <Logo />
        </div>

        <div class="form-section">
          <div class="form-card">
            <div class="card-glow"></div>
            <div class="card-content">
              <div class="form-header">
                <h2 class="form-title">{{ formTitle }}</h2>
                <el-select
                  v-model="currentLanguage"
                  class="language-select"
                  size="small"
                  @change="changeLanguage"
                >
                  <el-option
                    v-for="item in locales"
                    :key="item.value"
                    :label="item.label"
                    :value="item.value"
                  />
                </el-select>
              </div>
              <component :is="formComponent" />
            </div>
          </div>
        </div>
      </div>

      <div class="footer-section">
        <CopyRight />
      </div>
    </div>
  </div>
</template>
