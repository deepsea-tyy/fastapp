import {createRouter, createWebHashHistory, createWebHistory} from 'vue-router'
import hasAuth from '@/utils/permission/hasAuth.ts'
import hasRole from '@/utils/permission/hasRole.ts'
import hasUser from '@/utils/permission/hasUser.ts'
import {isEmpty} from 'radash'

const router = createRouter({
    history: import.meta.env.VITE_APP_ROUTE_MODE === 'history' ? createWebHistory() : createWebHashHistory(),
    routes: [
        {
            name: 'login',
            path: '/login',
            component: () => import('~/base/views/login/index.vue'),
            meta: {
                title: '登录',
                i18n: 'menu.login',
            },
        },
        {
            name: 'register',
            path: '/register',
            component: () => import('~/base/views/login/index.vue'),
            meta: {
                title: '注册',
                i18n: 'menu.register',
            },
        },
        {
            name: 'forgotPassword',
            path: '/forgot-password',
            component: () => import('~/base/views/login/index.vue'),
            meta: {
                title: '忘记密码',
                i18n: 'menu.forgotPassword',
            },
        },
    ],
})

router.beforeEach(async (to, from, next) => {
    const settingStore = useSettingStore()
    const userStore = useUserStore()
    if (userStore.isLogin) {
        if (to.name == 'login' || to.name == 'register' || to.name == 'forgotPassword') {
            next({
                path: '/',
                replace: true,
            })
            return
        }
        if (userStore.getUserInfo() === null) {
            await userStore.requestUserInfo()
            next({path: to.fullPath, query: to.query})
        } else {
            next()
        }
    } else {
        settingStore.getSettings('app').whiteRoute.includes(to.name as string)
            ? next()
            : next({name: 'login', query: {redirect: to.fullPath}})
    }
})

router.afterEach(async (to) => {
    const keepAliveStore = useKeepAliveStore()
    const iframeKeepAliveStore = useIframeKeepAliveStore()

    if (!isEmpty(to.meta.auth) && !hasAuth(to.meta.auth as string[])) {
        await router.push({path: '/403'})
        return
    }

    if (!isEmpty(to.meta.role) && !hasRole(to.meta.role as string[])) {
        await router.push({path: '/403'})
        return
    }

    if (!isEmpty(to.meta.user) && !hasUser(to.meta.user as string[])) {
        await router.push({path: '/403'})
        return
    }

    if (to.meta.cache && to.meta.type !== 'I') {
        const componentName = to.matched.at(-1)?.components?.default!.name
        if (componentName) {
            keepAliveStore.add(componentName)
        } else {
            console.warn(`[${to.meta.title}] 组件页面未设置组件名，将不会被缓存`)
        }
    }

    if (to.meta.type === 'I') {
        iframeKeepAliveStore.add(to.name)
    }
})

export default router
