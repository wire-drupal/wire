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

describe('MessageBag.take', () => {
    it('removes and returns the first entry that matches', () => {
        const bag = new MessageBag()
        bag.add('photos', { file: 'A' })
        bag.add('photos', { file: 'B' })

        expect(bag.take('photos', entry => entry.file === 'B')).toEqual({ file: 'B' })
        expect(bag.get('photos')).toEqual([{ file: 'A' }])
    })

    it('returns null when no entry matches', () => {
        const bag = new MessageBag()
        bag.add('photos', { file: 'A' })

        expect(bag.take('photos', entry => entry.file === 'B')).toBeNull()
        expect(bag.take('other', () => true)).toBeNull()
        expect(bag.get('photos')).toEqual([{ file: 'A' }])
    })
})
