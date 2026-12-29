<script setup lang="ts">
import type { Ref } from 'vue'
import { useMagicKeys, useResizeObserver } from '@vueuse/core'
import { ElDialog } from 'element-plus'
import { Minus, Plus } from '@element-plus/icons-vue'
import { useI18n } from 'vue-i18n'

defineOptions({ name: 'MaDialog' })

withDefaults(defineProps<{
  showFullscreen?: boolean
}>(), {
  showFullscreen: true,
})

const emit = defineEmits<{
  (e: 'ok', value: any): void
  (e: 'cancel', value: any): void
}>()

const dialogRef = ref<typeof ElDialog>() as Ref<typeof ElDialog>
const dialogWidth = ref<string>('55%')
const fullscreen = defineModel<boolean>('fullscreen', { default: false })
const okLoading = ref<boolean>(false)
const cancelLoading = ref<boolean>(false)
const fsIcon = reactive({
  todo: 'mingcute:fullscreen-line',
  exit: 'mingcute:fullscreen-exit-line',
})

function okLoadingState(state: boolean) {
  okLoading.value = state
}

function cancelLoadingState(state: boolean) {
  cancelLoading.value = state
}

const attrs = useAttrs()
const { t } = useI18n()

const isOpen = defineModel<boolean>({ default: false })
const collapsed = ref<boolean>(false)
const canCollapse = computed(() => attrs.modal == false)
const miniRef = ref<HTMLElement | null>(null)
const miniOffset = ref<{ left: number, top: number } | null>(null)
const miniDrag = ref<{ x: number, y: number, left: number, top: number } | null>(null)

function onMiniPointerDown(ev: PointerEvent) {
  if (ev.button != 0 || !miniRef.value)
    return
  const rect = miniRef.value.getBoundingClientRect()
  miniDrag.value = { x: ev.clientX, y: ev.clientY, left: rect.left, top: rect.top }
  miniOffset.value = { left: rect.left, top: rect.top }
  miniRef.value.setPointerCapture(ev.pointerId)
}

function onMiniPointerMove(ev: PointerEvent) {
  const start = miniDrag.value
  if (!start)
    return
  miniOffset.value = {
    left: start.left + (ev.clientX - start.x),
    top: start.top + (ev.clientY - start.y),
  }
}

function onMiniPointerUp(ev: PointerEvent) {
  if (!miniDrag.value)
    return
  miniDrag.value = null
  miniRef.value?.releasePointerCapture(ev.pointerId)
}

function toggleCollapse() {
  collapsed.value = !collapsed.value
}

watch(isOpen, (open) => {
  if (!open) {
    collapsed.value = false
    miniOffset.value = null
    miniDrag.value = null
  }
})

function ok() {
  emit('ok', { okLoadingState, attrs })
}

function cancel() {
  emit('cancel', { cancelLoadingState, attrs })
}

const { current } = useMagicKeys()
const keys = computed(() => Array.from(current))

watch(() => keys.value, async () => {
  const [one, two] = keys.value
  if (isOpen.value && one === 'control' && two === 'enter') {
    ok()
  }
})

onMounted(() => {
  useResizeObserver(document.body, (entries) => {
    const [entry] = entries
    const { width } = entry.contentRect
    // xs
    if (width < 768) {
      dialogWidth.value = (attrs?.xsWidth as string) ?? '90%'
    }
    // sm
    if (width >= 768 && width < 992) {
      dialogWidth.value = (attrs?.smWidth as string) ?? '75%'
    }
    // md
    if (width >= 992 && width < 1200) {
      dialogWidth.value = (attrs?.mdWidth as string) ?? '65%'
    }
    // lg
    if (width >= 1200 && width < 1920) {
      dialogWidth.value = (attrs?.lgWidth as string) ?? '55%'
    }
  })
})
</script>

<template>
  <ElDialog
    ref="dialogRef"
    v-model="isOpen"
    :fullscreen="fullscreen"
    :width="dialogWidth"
    draggable
    v-bind="$attrs"
    :style="[attrs.style, collapsed ? { display: 'none' } : null]"
  >
    <template #default>
      <div v-loading="$attrs.loading ?? false">
        <slot name="default" />
      </div>
    </template>
    <template #header>
      <div class="flex items-center justify-between">
        <div>
          <slot name="header">
            {{ $attrs.title ?? '' }}
          </slot>
        </div>
        <el-link
          v-if="showFullscreen"
          class="el-dialog__headerbtn relative !right-[2px] !-top-[6px]"
          underline="never"
          @click="() => fullscreen = !fullscreen"
        >
          <ma-svg-icon
            :name="fullscreen ? fsIcon.exit : fsIcon.todo"
            :size="15"
          />
        </el-link>
        <button
          v-if="canCollapse"
          type="button"
          class="el-dialog__headerbtn ma-dialog__collapse"
          :title="t('crud.searchFold')"
          @click.stop="toggleCollapse"
        >
          <el-icon class="el-dialog__close"><Minus /></el-icon>
        </button>
      </div>
    </template>
    <template #footer>
      <slot name="footerBefore" />
      <slot v-if="$attrs.footer" name="footer">
        <el-button type="primary" :loading="okLoading" @click="ok">
          {{ $attrs?.okText ?? `${t('crud.ok')} Ctrl + Enter` }}
        </el-button>
        <el-button :loading="cancelLoading" @click="cancel">
          {{ $attrs?.cancelText ?? `${t('crud.cancel')} Esc` }}
        </el-button>
      </slot>
      <slot name="footerAfter" />
    </template>
  </ElDialog>
  <div
    v-if="collapsed"
    ref="miniRef"
    class="ma-dialog__mini"
    :class="{ 'ma-dialog__mini--moved': miniOffset != null }"
    :style="miniOffset ? { left: `${miniOffset.left}px`, top: `${miniOffset.top}px` } : null"
    @pointerdown="onMiniPointerDown"
    @pointermove="onMiniPointerMove"
    @pointerup="onMiniPointerUp"
    @pointercancel="onMiniPointerUp"
  >
    <span class="ma-dialog__mini-title">{{ $attrs.title ?? '' }}</span>
    <button
      type="button"
      class="ma-dialog__mini-expand"
      :title="t('crud.searchUnFold')"
      @pointerdown.stop
      @click.stop="toggleCollapse"
    >
      <el-icon><Plus /></el-icon>
    </button>
  </div>
</template>

<style scoped lang="scss">
.ma-dialog__collapse {
  right: 48px;
}

.ma-dialog__mini {
  position: fixed;
  top: 5vh;
  left: 50%;
  z-index: 3000;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 160px;
  height: 40px;
  padding: 0 8px 0 16px;
  box-sizing: border-box;
  border-radius: var(--el-border-radius-base);
  background: var(--el-bg-color);
  box-shadow: var(--el-box-shadow);
  touch-action: none;
  cursor: move;
}

.ma-dialog__mini--moved {
  transform: none;
}

.ma-dialog__mini-title {
  flex: 1;
  min-width: 0;
  font-size: var(--el-dialog-title-font-size);
  line-height: var(--el-dialog-font-line-height);
  color: var(--el-text-color-primary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ma-dialog__mini-expand {
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  padding: 0;
  border: none;
  background: transparent;
  color: var(--el-color-info);
  cursor: pointer;

  &:hover {
    color: var(--el-color-primary);
  }
}
</style>
