import { describe, it, expect, vi, beforeEach } from 'vitest'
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

function loadInit() {
    // Run the file as a classic script, the way Drupal loads it.
    new Function(initSource)()
}

describe('dist/init.js', () => {
    beforeEach(() => {
        document.body.innerHTML = ''
        window.Drupal = { behaviors: {} }
        window.wire = fakeWire()
    })

    it('starts at once when the page has already loaded', () => {
        expect(document.readyState).not.toBe('loading')

        loadInit()

        expect(window.wire.start).toHaveBeenCalledTimes(1)
    })

    it('rescans when Drupal attaches new markup', () => {
        loadInit()

        window.Drupal.behaviors.wire.attach(document.body, {})

        expect(window.wire.rescan).toHaveBeenCalledTimes(1)
    })

    it('removes only the components inside markup that Drupal unloads', () => {
        document.body.innerHTML = '<div id="modal"><div id="inside"></div></div><div id="outside"></div>'
        const inside = { id: 'a', el: document.getElementById('inside') }
        const outside = { id: 'b', el: document.getElementById('outside') }
        window.wire.components.addComponent(inside)
        window.wire.components.addComponent(outside)
        loadInit()

        const modal = document.getElementById('modal')
        window.Drupal.behaviors.wire.detach(modal, {}, 'move')
        expect(window.wire.components.removeComponent).not.toHaveBeenCalled()

        window.Drupal.behaviors.wire.detach(modal, {}, 'unload')
        expect(window.wire.components.components()).toEqual([outside])
    })
})
