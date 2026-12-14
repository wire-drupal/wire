import { describe, it, expect } from 'vitest'
import MessageBag from '@/MessageBag'

describe('MessageBag.shift', () => {
    it('returns null for a name that was never added', () => {
        expect(new MessageBag().shift('photo')).toBeNull()
    })

    it('returns null when all entries were taken', () => {
        const bag = new MessageBag()
        bag.add('photo', 'a')
        bag.shift('photo')

        expect(bag.shift('photo')).toBeNull()
    })

    it('returns the entries in order', () => {
        const bag = new MessageBag()
        bag.add('photo', 'a')
        bag.add('photo', 'b')

        expect(bag.shift('photo')).toBe('a')
        expect(bag.shift('photo')).toBe('b')
    })
})
