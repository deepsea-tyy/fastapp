export default defineComponent({
  name: 'MineIframe',
  setup() {
    const route = useRoute()
    const routers = useRouter().getRoutes()
    const iframeStore = useIframeKeepAliveStore()

    return () => (
      <div class="mine-layout h-full w-full overflow-hidden">
        {iframeStore.iframeList?.map((name: string) => {
          return (
            <iframe
              class="h-full w-full"
              frameborder="0"
              src={routers.find(item => item.name === name)!.meta!.link}
              v-show={route.name === name}
            />
          )
        })}
      </div>
    )
  },
})
