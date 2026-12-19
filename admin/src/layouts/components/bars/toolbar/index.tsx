import MineRightBar from './components/right-bar.tsx'
import '@/layouts/style/toolbar.scss'

export default defineComponent({
  name: 'Toolbar',
  setup() {
    return () => (
      <div class="mine-toolbar overflow-hidden">
        <MineRightBar />
      </div>
    )
  },
})
