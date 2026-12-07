import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import SkeletonBlock from '../src/components/skeletons/SkeletonBlock.vue'

describe('SkeletonBlock', () => {
  it('renders a hidden block with default dimensions', () => {
    const wrapper = mount(SkeletonBlock)
    const block = wrapper.find('.skeleton-block')

    expect(block.exists()).toBe(true)
    expect(block.attributes('aria-hidden')).toBe('true')
    expect(block.element.style.width).toBe('100%')
    expect(block.element.style.height).toBe('1em')
    expect(block.element.style.borderRadius).toBe('var(--radius-sm)')
  })

  it('applies width, height and radius props', () => {
    const wrapper = mount(SkeletonBlock, {
      props: { width: '120px', height: '2rem', radius: 'var(--radius)' },
    })
    const block = wrapper.find('.skeleton-block')

    expect(block.element.style.width).toBe('120px')
    expect(block.element.style.height).toBe('2rem')
    expect(block.element.style.borderRadius).toBe('var(--radius)')
  })

  it('renders a single empty element without content', () => {
    const wrapper = mount(SkeletonBlock)

    expect(wrapper.element.tagName).toBe('SPAN')
    expect(wrapper.text()).toBe('')
  })
})
