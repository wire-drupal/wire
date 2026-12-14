import { describe, it, expect, vi, afterEach } from 'vitest'
import Connection from '@/connection'

function fakeMessage() {
    return {
        payload: () => ({
            fingerprint: { id: 'abc', name: 'counter', locale: 'en', path: '/node/1', method: 'GET' },
            serverMemo: {},
            updates: [],
        }),
        component: { receiveMessage() {}, messageSendFailed() {} },
    }
}

describe('Connection.sendMessage', () => {
    afterEach(() => vi.unstubAllGlobals())

    it('asks the browser to send the page URL as Referer, even when the page policy is stricter', () => {
        // A promise that never settles: the response handling does not run.
        const fetchMock = vi.fn(() => new Promise(() => {}))
        vi.stubGlobal('fetch', fetchMock)

        new Connection().sendMessage(fakeMessage())

        expect(fetchMock).toHaveBeenCalledTimes(1)
        const [url, init] = fetchMock.mock.calls[0]
        expect(url).toBe(`${window.location.origin}/wire/message/counter`)
        expect(init.referrerPolicy).toBe('same-origin')
        // Browsers ignore "Referer" set from JS: it is a forbidden header name.
        expect(init.headers).not.toHaveProperty('Referer')
    })
})
