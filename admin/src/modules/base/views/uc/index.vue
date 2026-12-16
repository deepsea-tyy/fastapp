<i18n lang="yaml">
en:
  change:
    info: Account info
    password: Modify password
    google2fa: Google 2FA
  changeInfo:
    nicknameLabel: Nick name
    signedLabel: Signed
    nicknamePlaceholder: please input nickname
    signedPlaceholder: please input signed
    avatarLabel: Avatar
    avatarSelect: Select image
    old_passwordLabel: Old password
    new_passwordLabel: New password
    new_password_confirmationLabel: Confirm password
    old_passwordPlaceholder: please input old password
    new_passwordPlaceholder: please input new password
    new_password_confirmationPlaceholder: please input confirm password
zh_CN:
  change:
    info: 账户信息
    password: 修改密码
    google2fa: Google 2FA
  changeInfo:
    nicknameLabel: 昵称
    signedLabel: 个人签名
    nicknamePlaceholder: 请输入昵称
    signedPlaceholder: 请输入个人签名
    avatarLabel: 头像
    avatarSelect: 选择图片
    old_passwordLabel: 旧密码
    new_passwordLabel: 新密码
    new_password_confirmationLabel: 确认密码
    old_passwordPlaceholder: 请输入旧密码
    new_passwordPlaceholder: 请输入新密码
    new_password_confirmationPlaceholder: 请输入确认密码
zh_TW:
  change:
    info: 帳戶資訊
    password: 修改密碼
    google2fa: Google 2FA
  changeInfo:
    nicknameLabel: 昵稱
    signedLabel: 個人簽名
    nicknamePlaceholder: 請輸入昵稱
    signedPlaceholder: 請輸入個人簽名
    avatarLabel: 頭像
    avatarSelect: 選擇圖片
    old_passwordLabel: 舊密碼
    new_passwordLabel: 新密碼
    new_password_confirmationLabel: 確認密碼
    old_passwordPlaceholder: 請輸入舊密碼
    new_passwordPlaceholder: 請輸入新密碼
    new_password_confirmationPlaceholder: 請輸入確認密碼
</i18n>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useMessage } from '@/hooks/useMessage.ts'
import { formatFileUrl, parseFilePath } from '@/utils/common.ts'
import { ucTabRegistry } from '@/config/uc.config.ts'
import MaResourcePicker from '@/components/ma-resource-picker/index.vue'
import type { Resource } from '@/components/ma-resource-picker/type.ts'
import UcGoogle2faPane from './UcGoogle2faPane.vue'

defineOptions({ name: 'UcIndex' })

const { t } = useI18n({ useScope: 'local' })
const { t: gt } = useI18n({ useScope: 'global' })

const msg = useMessage()
const userStore = useUserStore()
const pluginTabs = ucTabRegistry.getTabs()
const selected = ref(pluginTabs[0]?.name ?? 'google2fa')
const isSubmitting = ref(false)

const profileForm = reactive({
  nickname: userStore.getUserInfo().nickname,
  signed: userStore.getUserInfo().signed,
})

const avatar = ref<string>(formatFileUrl(userStore.getUserInfo().avatar))
const avatarPickerVisible = ref(false)

function openAvatarPicker() {
  avatarPickerVisible.value = true
}

function onAvatarConfirm(selected: Resource[]) {
  const resource = selected[0]
  if (!resource?.url)
    return
  avatar.value = formatFileUrl(resource.url) as string
}

const passwordForm = reactive({
  old_password: '',
  new_password: '',
  new_password_confirmation: '',
})

function update(data: Record<string, any>) {
  return useHttp().post('/admin/permission/update', data)
}

async function submitProfile() {
  isSubmitting.value = true
  const response: any = await useHttp().post('/admin/account/updateInfo', {
    nickname: profileForm.nickname,
    signed: profileForm.signed,
    avatar: parseFilePath(avatar.value),
  })
  if (response.code === 200) {
    msg.success(gt('crud.updateSuccess'))
    userStore.getUserInfo().nickname = profileForm.nickname
    userStore.getUserInfo().signed = profileForm.signed
    userStore.getUserInfo().avatar = avatar.value
  }
  isSubmitting.value = false
}

async function submitPassword() {
  isSubmitting.value = true
  try {
    await update(passwordForm)
    msg.success(gt('crud.updateSuccess'))
    passwordForm.old_password = ''
    passwordForm.new_password = ''
    passwordForm.new_password_confirmation = ''
  }
  catch {
    // 错误提示由 http 拦截器统一处理
  }
  finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <div class="h-full min-h-0 overflow-hidden bg-gray-1 dark-bg-dark-6">
    <div class="mine-card uc-page-card">
      <el-tabs v-model="selected" tab-position="left" class="uc-tabs">
        <el-tab-pane
          v-for="tab in pluginTabs"
          :key="tab.name"
          :label="gt(tab.i18n)"
          :name="tab.name"
          lazy
        >
          <component :is="tab.component" />
        </el-tab-pane>

        <el-tab-pane :label="t('change.google2fa')" name="google2fa" lazy>
          <UcGoogle2faPane />
        </el-tab-pane>

        <el-tab-pane :label="t('change.info')" name="userinfo" lazy>
          <form class="mine-form uc-form" @submit.prevent="submitProfile">
            <div class="mine-form-item">
              <div class="mine-form-item-title">
                {{ t('changeInfo.avatarLabel') }}
              </div>
              <div class="avatar-picker" @click="openAvatarPicker">
                <el-image :src="avatar" fit="cover" class="avatar-picker__image">
                  <template #error>
                    <div class="avatar-picker__placeholder">
                      <ma-svg-icon name="material-symbols:folder-open-outline-rounded" :size="24" />
                      <span>{{ t('changeInfo.avatarSelect') }}</span>
                    </div>
                  </template>
                </el-image>
              </div>
            </div>
            <div class="mine-form-item">
              <div class="mine-form-item-title">
                {{ t('changeInfo.nicknameLabel') }}
              </div>
              <m-input
                v-model="profileForm.nickname"
                name="nickname"
                :placeholder="t('changeInfo.nicknamePlaceholder')"
              />
            </div>
            <div class="mine-form-item">
              <div class="mine-form-item-title">
                {{ t('changeInfo.signedLabel') }}
              </div>
              <m-textarea
                v-model="profileForm.signed"
                :placeholder="t('changeInfo.signedPlaceholder')"
              />
            </div>
            <m-button
              type="submit"
              class="mt-5 !bg-[rgb(var(--ui-primary))] !text-gray-1"
              :class="{ loading: isSubmitting }"
            >
              {{ gt('crud.save') }}
            </m-button>
          </form>
          <MaResourcePicker
            v-model:visible="avatarPickerVisible"
            default-file-type="image"
            @confirm="onAvatarConfirm"
          />
        </el-tab-pane>

        <el-tab-pane :label="t('change.password')" name="password" lazy>
          <form class="mine-form uc-form" @submit.prevent="submitPassword">
            <div class="mine-form-item">
              <div class="mine-form-item-title">
                {{ t('changeInfo.old_passwordLabel') }}
              </div>
              <m-input
                v-model="passwordForm.old_password"
                type="password"
                name="old_password"
                :placeholder="t('changeInfo.old_passwordPlaceholder')"
              />
            </div>
            <div class="mine-form-item">
              <div class="mine-form-item-title">
                {{ t('changeInfo.new_passwordLabel') }}
              </div>
              <m-input
                v-model="passwordForm.new_password"
                type="password"
                name="new_password"
                :placeholder="t('changeInfo.new_passwordPlaceholder')"
              />
            </div>
            <div class="mine-form-item">
              <div class="mine-form-item-title">
                {{ t('changeInfo.new_password_confirmationLabel') }}
              </div>
              <m-input
                v-model="passwordForm.new_password_confirmation"
                type="password"
                name="new_password_confirmation"
                :placeholder="t('changeInfo.new_password_confirmationPlaceholder')"
              />
            </div>
            <m-button
              type="submit"
              class="mt-5 !bg-[rgb(var(--ui-primary))] !text-gray-1"
              :class="{ loading: isSubmitting }"
            >
              {{ gt('crud.save') }}
            </m-button>
          </form>
        </el-tab-pane>
      </el-tabs>
    </div>
  </div>
</template>

<style scoped lang="scss">
.uc-page-card {
  @apply h-[calc(100%-12px)] min-h-0 m-3 mb-0;
}

.uc-tabs {
  @apply h-full min-h-0;
}

.uc-tabs :deep(.el-tabs__content) {
  @apply h-full min-h-0 overflow-y-auto;
  scrollbar-width: none;
}

.uc-tabs :deep(.el-tabs__content::-webkit-scrollbar) {
  display: none;
}

.uc-tabs :deep(.el-tab-pane) {
  @apply h-full;
}

.uc-form {
  @apply w-full max-w-xl py-1;
}

.mine-form-item-title {
  @apply text-left text-sm mt-3 mb-1.5;
}

.avatar-picker {
  @apply relative w-[120px] h-[120px] rounded-md overflow-hidden cursor-pointer
    b-1 b-dashed b-gray-3 dark-b-dark-50 transition-all duration-300;

  &:hover {
    @apply b-[rgb(var(--ui-primary))] text-[rgb(var(--ui-primary))];
  }
}

.avatar-picker__image {
  @apply w-full h-full;
}

.avatar-picker__placeholder {
  @apply flex flex-col items-center justify-center h-full gap-2 text-sm text-gray-5 dark-text-gray-4;
}
</style>
