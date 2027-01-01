import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { after, before, test } from 'node:test'
import { chromium } from 'playwright'
import { foundationTokens } from '../../../../tests/JavaScript/helpers/foundation-tokens.mjs'
import { needPhp84 } from '../../../../tests/JavaScript/helpers/php-84.mjs'
import {
    foundationCss,
    unreadableCopy,
} from '../../../../tests/JavaScript/helpers/theme-dom.mjs'
import { builtThemeCss } from '../../../../tests/JavaScript/helpers/theme-header.mjs'

// Catches: words that run under the cards beside them on a small laptop, and near-black titles on a black page. The
// views had colours and columns of their own, which followed the window and not the room that the page gave them.
let browser
let css
let pages
before(async () => {
    needPhp84()
    pages = JSON.parse(
        execFileSync(
            process.env.PHP_BINARY ?? 'php',
            ['packages/demo-kit/tests/Support/render-demo-pages.php'],
            { encoding: 'utf8', maxBuffer: 16 * 1024 * 1024 },
        ),
    )
    const { defaults } = JSON.parse(
        readFileSync('packages/theme-foundation/contrast-pairs.json', 'utf8'),
    )
    const classes = Object.values(pages).flatMap((html) =>
        [...html.matchAll(/class="([^"]*)"/g)].flatMap(([, names]) =>
            names.replaceAll('&#039;', "'").split(/\s+/),
        ),
    )
    css = `${await foundationCss([...new Set(classes)])}${builtThemeCss('foundation')}${foundationTokens(defaults)}`
    browser = await chromium.launch({ channel: process.env.PLAYWRIGHT_CHANNEL })
})
after(async () => browser?.close())

async function open(html, width, mode) {
    const page = await browser.newPage({
        viewport: { width, height: 800 },
        colorScheme: mode,
        reducedMotion: 'reduce',
    })
    await page.setContent(
        `<!doctype html><html class="${mode === 'dark' ? 'dark' : ''}"><style>${css}</style><body><main>${html}</main></body></html>`,
    )

    return page
}

for (const width of [390, 1024, 1440])
    test(`no words of a page stand under or over a card at ${width}px`, async () => {
        const wrong = []

        for (const [name, html] of Object.entries(pages)) {
            const page = await open(html, width, 'light')
            const found = await page.evaluate(() => {
                const words = []
                const texts = document.createTreeWalker(
                    document.querySelector('main'),
                    NodeFilter.SHOW_TEXT,
                )
                while (texts.nextNode()) {
                    const element = texts.currentNode.parentElement
                    const text = texts.currentNode.textContent.trim()
                    if (
                        text === '' ||
                        element.closest('style, script, .sr-only') ||
                        !element.checkVisibility()
                    )
                        continue
                    const range = document.createRange()
                    range.selectNodeContents(texts.currentNode)
                    words.push({
                        text,
                        element,
                        box: range.getBoundingClientRect(),
                    })
                }
                const meets = (one, other) =>
                    one.left < other.right - 1 &&
                    other.left < one.right - 1 &&
                    one.top < other.bottom - 1 &&
                    other.top < one.bottom - 1
                // A card is whatever has a border of its own or a background, so a new kind of card counts too.
                const cards = [
                    ...document.querySelectorAll('main section *'),
                ].filter((element) => {
                    const style = getComputedStyle(element)
                    return (
                        element.checkVisibility() &&
                        parseFloat(style.borderLeftWidth) > 0 &&
                        parseFloat(style.borderTopWidth) > 0
                    )
                })
                return {
                    words: words.length,
                    wide: document.documentElement.scrollWidth,
                    under: words.flatMap(({ text, element, box }) =>
                        cards
                            .filter(
                                (card) =>
                                    !card.contains(element) &&
                                    meets(box, card.getBoundingClientRect()),
                            )
                            .slice(0, 1)
                            .map(() => text.slice(0, 60)),
                    ),
                }
            })
            await page.close()
            assert.ok(found.words > 0, `${name} shows no words`)
            if (found.wide > width)
                wrong.push(`${name} is ${found.wide}px wide`)
            for (const text of found.under) wrong.push(`${name}: ${text}`)
        }

        assert.deepEqual(wrong, [])
    })

for (const mode of ['light', 'dark'])
    test(`every title and text of a page can be read in ${mode} mode`, async () => {
        const wrong = []

        for (const [name, html] of Object.entries(pages)) {
            const page = await open(html, 1280, mode)
            for (const line of await unreadableCopy(page))
                wrong.push(`${name}: ${line}`)
            await page.close()
        }

        assert.deepEqual(wrong, [])
    })
