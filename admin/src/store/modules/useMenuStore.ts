
import { useI18n } from 'vue-i18n'
import type { MineRoute } from '#/global'

const useMenuStore = defineStore(
  'useMenuStore',
  () => {
    const { t } = useI18n()
    const route = useRoute()
    const router = useRouter()
    const routeStore = useRouteStore()
    const settingStore = useSettingStore()
    const allMenu = ref<MineRoute.routeRecord[]>([])

    function setSubAsideWidthByDefault() {
      settingStore.setSubAsideWidth(
        settingStore.getMenuCollapseState()
          ? 'var(--mine-g-sub-aside-collapse-width)'
          : 'var(--mine-g-sub-aside-width)',
      )
    }

    function init() {
      watch((): any => routeStore.routesRaw, (routesRaw: MineRoute.routeRecord[]) => {
        allMenu.value = routesRaw.find((route: any): boolean => route.path === '/')?.children as MineRoute.routeRecord[] ?? []
      }, { immediate: true, deep: true })

      watch((): any => route.name, async (newName: string, oldName: string) => {
        const newRoute = router.getRoutes().find((route: any): boolean => route.name === newName)
        const oldRoute = router.getRoutes().find((route: any): boolean => route.name === oldName)

        settingStore.setTitle(route?.meta?.i18n ? t(route.meta.i18n as string) : route.meta.title as string)

        await usePluginStore().callHooks('routerRedirect', { oldRoute, newRoute }, router)
      }, { deep: true })

      setSubAsideWidthByDefault()
    }

    return {
      allMenu,
      init,
      setSubAsideWidthByDefault,
    }
  },
)

export default useMenuStore
