import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { after, before, test } from 'node:test'
import { chromium } from 'playwright'
import { needPhp84 } from '../../../../tests/JavaScript/helpers/php-84.mjs'
import {
    bladeCandidates,
    foundationCss,
    renderedContrast,
} from '../../../../tests/JavaScript/helpers/theme-dom.mjs'
import {
    builtThemeCss,
    headerMarkup,
} from '../../../../tests/JavaScript/helpers/theme-header.mjs'

// Catches: the opening section of the demo's home page with no space of its own, so that its first line stands against
// the menu and its buttons against its lower edge. The padding was written with a name CSS does not know, which no
// other test sees: the page renders, and every word is there.
const room = 24

let browser
let css
let opening
before(async () => {
    needPhp84()
    opening = execFileSync(
        process.env.PHP_BINARY ?? 'php',
        ['packages/demo-kit/tests/Support/render-homepage-opening.php'],
        { encoding: 'utf8' },
    )
    const carousel = readFileSync('node_modules/swiper/swiper.css', 'utf8')
    const utilities = await foundationCss([
        '@container',
        'container',
        'px-[6%]',
        'widget',
        ...bladeCandidates(
            'packages/demo-kit/resources/views/components/widget/homepage-section.blade.php',
        ),
    ])
    css = `${carousel}${utilities}${builtThemeCss('foundation')}`
    browser = await chromium.launch({ channel: process.env.PLAYWRIGHT_CHANNEL })
})
after(async () => browser?.close())

for (const mode of ['light', 'dark'])
    for (const width of [360, 768, 1010, 1280])
        test(`the opening section keeps clear of the menu and of its own edges at ${width}px, ${mode}`, async () => {
            const page = await browser.newPage({
                viewport: { width, height: 800 },
                colorScheme: mode,
                reducedMotion: 'reduce',
            })
            try {
                await page.setContent(
                    `<!doctype html><html class="${mode === 'dark' ? 'dark' : ''}"><style>${css}</style><body><header>${headerMarkup('foundation', ['Home', 'Pricing', 'Contact'])}</header><main>${opening}</main></body></html>`,
                )
                const at = await page.evaluate(() => {
                    const box = (selector) => {
                        const { top, bottom } = document
                            .querySelector(selector)
                            .getBoundingClientRect()
                        return { top, bottom }
                    }
                    return {
                        menu: box('header'),
                        section: box('main > section'),
                        words: box('.capell-home-hero-copy'),
                        buttons: box(
                            '.capell-home-hero-copy > div:last-of-type',
                        ),
                        wide: document.documentElement.scrollWidth,
                    }
                })
                assert.ok(at.menu.bottom > 0, 'The menu has no height')
                assert.ok(
                    at.section.top >= at.menu.bottom,
                    `The section starts at ${at.section.top}px, under the menu that ends at ${at.menu.bottom}px`,
                )
                assert.ok(
                    at.words.top - at.menu.bottom >= room,
                    `${at.words.top - at.menu.bottom}px between the menu and the first line`,
                )
                assert.ok(
                    at.section.bottom - at.buttons.bottom >= room,
                    `${at.section.bottom - at.buttons.bottom}px under the buttons`,
                )
                assert.ok(
                    at.wide <= width,
                    `The page is ${at.wide}px wide on a ${width}px screen`,
                )
                // The pause button of the photographs takes its colour from this plate, which stays light in dark mode.
                const contrast = await renderedContrast(
                    page.locator('.capell-home-hero-carousel-controls'),
                )
                assert.ok(
                    contrast >= 4.5,
                    `The pause button has a contrast of ${contrast.toFixed(2)}:1`,
                )
                // Catches: a light opening on a dark page, or words on it that can hardly be read.
                const title = page.locator('.capell-home-hero-title')
                const legible = await renderedContrast(title)
                assert.ok(
                    legible >= 4.5,
                    `The title has a contrast of ${legible.toFixed(2)}:1`,
                )
                const ink = await title.evaluate((element) =>
                    getComputedStyle(element)
                        .color.match(/[\d.]+/g)
                        .map(Number),
                )
                assert.equal(
                    ink[0] > 128,
                    mode === 'dark',
                    'The opening is light on a dark page, or dark on a light one',
                )
                if (width === 1280)
                    assert.ok(
                        at.section.bottom <= 800,
                        `The section ends at ${at.section.bottom}px, below an 800px window`,
                    )
            } finally {
                await page.close()
            }
        })
