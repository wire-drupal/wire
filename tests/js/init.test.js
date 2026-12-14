import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const initSource = readFileSync(resolve(__dirname, '../../dist/init.js'), 'utf8')

function fakeWire() {
    const byId = {}
    return {
        start: vi.fn(),
        rescan: vi.fn(),
        components: {
            components: () => Object.values(byId),
            addComponent: component => (byId[component.id] = component),
            removeComponent: vi.fn(component => delete byId[component.id]),
        },
    }
}

// The listeners that init.js adds, so that each test starts clean.
let added = []

function recordListeners(target) {
    const original = target.addEventListener
    return vi.spyOn(target, 'addEventListener').mockImplementation(function (type, listener, options) {
        added.push([target, type, listener, options])
        return original.call(this, type, listener, options)
    })
}

function loadInit() {
    // Run the file as a classic script, the way Drupal loads it.
    new Function(initSource)()
}

function setReadyState(state) {
    Object.defineProperty(document, 'readyState', { configurable: true, get: () => state })
}

describe('dist/init.js', () => {
    beforeEach(() => {
        document.body.innerHTML = ''
        window.Drupal = { behaviors: {} }
        window.wire = fakeWire()
        recordListeners(window)
        recordListeners(document)
    })

    afterEach(() => {
        added.forEach(([target, type, listener, options]) => target.removeEventListener(type, listener, options))
        added = []
        delete document.readyState
        vi.restoreAllMocks()
        vi.useRealTimers()
    })

    it('starts at once when the page has already loaded', () => {
        expect(document.readyState).not.toBe('loading')

        loadInit()

        expect(window.wire.start).toHaveBeenCalledTimes(1)
    })

    it('starts on DOMContentLoaded while the page is loading', () => {
        setReadyState('loading')

        loadInit()
        expect(window.wire.start).not.toHaveBeenCalled()

        document.dispatchEvent(new Event('DOMContentLoaded'))
        expect(window.wire.start).toHaveBeenCalledTimes(1)
    })

    it('starts once when Alpine initializes first', () => {
        setReadyState('loading')
        loadInit()

        window.dispatchEvent(new Event('alpine:initializing'))
        document.dispatchEvent(new Event('DOMContentLoaded'))
        window.dispatchEvent(new Event('alpine:initializing'))

        expect(window.wire.start).toHaveBeenCalledTimes(1)
    })

    it('does not rescan when Drupal attaches before Wire starts', () => {
        setReadyState('loading')
        loadInit()

        window.Drupal.behaviors.wire.attach(document.body, {})
        expect(window.wire.rescan).not.toHaveBeenCalled()

        document.dispatchEvent(new Event('DOMContentLoaded'))
        expect(window.wire.start).toHaveBeenCalledTimes(1)
    })

    it('starts without Drupal', () => {
        delete window.Drupal

        expect(loadInit).not.toThrow()
        expect(window.wire.start).toHaveBeenCalledTimes(1)
    })

    it('registers the behavior when a deferred drupal.js loads after it', () => {
        setReadyState('loading')
        delete window.Drupal
        loadInit()

        // drupal.js runs, then drupal.init.js attaches on DOMContentLoaded.
        window.Drupal = { behaviors: {} }
        document.addEventListener('DOMContentLoaded', () => window.Drupal.behaviors.wire.attach(document, {}))
        document.dispatchEvent(new Event('DOMContentLoaded'))

        expect(window.wire.start).toHaveBeenCalledTimes(1)
        expect(window.wire.rescan).toHaveBeenCalledTimes(1)
    })

    it('rescans when Drupal attaches new markup', () => {
        loadInit()

        window.Drupal.behaviors.wire.attach(document.body, {})

        expect(window.wire.rescan).toHaveBeenCalledTimes(1)
    })

    it('removes the components whose markup Drupal unloads and removes', () => {
        vi.useFakeTimers()
        document.body.innerHTML = '<div id="modal"><div id="inside"></div></div><div id="outside"></div>'
        const inside = { id: 'a', el: document.getElementById('inside') }
        const outside = { id: 'b', el: document.getElementById('outside') }
        window.wire.components.addComponent(inside)
        window.wire.components.addComponent(outside)
        loadInit()

        const modal = document.getElementById('modal')
        window.Drupal.behaviors.wire.detach(modal, {}, 'move')
        modal.remove()
        vi.runAllTimers()
        expect(window.wire.components.removeComponent).not.toHaveBeenCalled()

        window.Drupal.behaviors.wire.detach(modal, {}, 'unload')
        vi.runAllTimers()
        expect(window.wire.components.components()).toEqual([outside])
    })

    it('keeps the components in a dialog that closes but stays in the document', () => {
        vi.useFakeTimers()
        document.body.innerHTML = '<div id="dialog"><div id="inside"></div></div>'
        const inside = { id: 'a', el: document.getElementById('inside') }
        window.wire.components.addComponent(inside)
        loadInit()

        // Drupal.dialog() close: detach with 'unload', the markup stays.
        window.Drupal.behaviors.wire.detach(document.getElementById('dialog'), {}, 'unload')
        vi.runAllTimers()

        expect(window.wire.components.components()).toEqual([inside])
    })

    it('removes the old component before it rescans new markup with the same id', () => {
        document.body.innerHTML = '<div id="wrapper"><div id="old"></div></div>'
        const old = { id: 'a', el: document.getElementById('old') }
        window.wire.components.addComponent(old)
        window.wire.rescan = vi.fn(() => {
            expect(window.wire.components.components()).toEqual([])
        })
        loadInit()

        // Drupal AJAX: detach, replace, attach, all in one task.
        const wrapper = document.getElementById('wrapper')
        window.Drupal.behaviors.wire.detach(wrapper, {}, 'unload')
        wrapper.innerHTML = '<div id="new"></div>'
        window.Drupal.behaviors.wire.attach(wrapper, {})

        expect(window.wire.components.removeComponent).toHaveBeenCalledWith(old)
        expect(window.wire.rescan).toHaveBeenCalledTimes(1)
    })
})
