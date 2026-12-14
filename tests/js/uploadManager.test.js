import { describe, it, expect, vi } from 'vitest'
import UploadManager from '@/component/UploadManager'

function fakeComponent() {
    const listeners = {}
    return {
        targetedLoadingElsByAction: {},
        genericLoadingEls: [],
        currentlyActiveUploadLoadingEls: [],
        on: (event, callback) => (listeners[event] = callback),
        call: vi.fn(),
        // What the server emits back to the component.
        receive: (event, ...params) => listeners[event](...params),
    }
}

function uploadManager() {
    const component = fakeComponent()
    const manager = new UploadManager(component)
    manager.registerListeners()
    return { component, manager }
}

describe('UploadManager', () => {
    it('runs the removal callback of the file that the server removed', () => {
        const { component, manager } = uploadManager()
        const removedA = vi.fn()
        const removedB = vi.fn()
        manager.removeUpload('photos', 'A', removedA)
        manager.removeUpload('photos', 'B', removedB)

        component.receive('upload:removed', 'photos', 'B')

        expect(removedB).toHaveBeenCalledWith('B')
        expect(removedA).not.toHaveBeenCalled()
    })

    it('does not run a stale removal callback for a server-side removal', () => {
        const { component, manager } = uploadManager()
        const removedA = vi.fn()
        // The server no longer has A, so it sends no upload:removed for it.
        manager.removeUpload('photos', 'A', removedA)

        // A server-side removeUpload('photos', 'B').
        expect(() => component.receive('upload:removed', 'photos', 'B')).not.toThrow()

        expect(removedA).not.toHaveBeenCalled()
    })

    it('ignores upload:finished and upload:errored without a pending upload', () => {
        const { component } = uploadManager()

        expect(() => component.receive('upload:finished', 'photo', ['tmp-1'])).not.toThrow()
        expect(() => component.receive('upload:errored', 'photo')).not.toThrow()
        expect(component.call).not.toHaveBeenCalled()
    })

    it('starts the next queued upload after one finishes', () => {
        const { component, manager } = uploadManager()
        const first = vi.fn()
        manager.upload('photo', new File(['a'], 'a.txt'), first, () => {}, () => {})
        manager.upload('photo', new File(['b'], 'b.txt'), () => {}, () => {}, () => {})
        expect(component.call).toHaveBeenCalledTimes(1)

        component.receive('upload:finished', 'photo', ['tmp-a'])

        expect(first).toHaveBeenCalledWith('tmp-a')
        expect(component.call).toHaveBeenCalledTimes(2)
        expect(component.call.mock.calls[1][0]).toBe('startUpload')
    })
})
