import { useI18n } from 'vue-i18n'

export default defineComponent({
  name: 'SystemInfo',
  setup() {
    const { t } = useI18n()
    const { getDropdownMenu } = useUserStore()
    const dropdownMenuState = getDropdownMenu()
    const { pkg, lastBuildTime } = __MINE_SYSTEM_INFO__
    const showSystemInfo = computed(() => useSettingStore().getSettings('toolBars').find((item: { name: string }) => item.name == 'systemInfo').show)

    return () => (
      <>
        {showSystemInfo.value && (
          <m-drawer
            contentClass="w-380px lg:w-[450px] overflow-hidden"
            v-model={dropdownMenuState.systemInfo}
            title={t('base.userBar.systemInfo')}
          >
            <div class="mb-5 mt-2 text-left text-lg">
              {t('base.runtime.coreInfo')}
            </div>
            <div class="mine-desc-info">
              <div class="mine-desc-label">{t('base.runtime.lastBuildTime')}</div>
              <div class="mine-desc-value">{lastBuildTime}</div>
            </div>
            <div class="mine-desc-info">
              <div class="mine-desc-label">{t('base.runtime.systemVersion')}</div>
              <div class="mine-desc-value">{`v${pkg.version}`}</div>
            </div>
            <div class="h-3"></div>
          </m-drawer>
        )}
      </>
    )
  },
})
