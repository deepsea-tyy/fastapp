
import type { Router } from 'vue-router'
import type { MineRoute } from '#/global'

export default async function menuGotoHandle(router: Router, route: MineRoute.routeRecord) {
  switch (route?.meta?.type) {
    case 'L':
      window.open(route.meta?.link, '_blank')
      break
    case 'I':
      await router.push({ path: route.path })
      break
    default :
      if (route?.redirect ?? undefined) {
        await router.push({ path: route.redirect })
      }
      else if (route.path && (route.component || route.components)) {
        await router.push({ path: route.path })
      }
      else if (route?.children?.length) {
        await menuGotoHandle(router, route.children[0])
      }
      break
  }
}
