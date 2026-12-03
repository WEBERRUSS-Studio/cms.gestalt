# Third-party notices

Every work that is not written in this repository but is **committed to it** is
listed here, with the license text where the license asks for one to travel with
the copy. Dependency manifests are not listed file by file: `composer.json` and
`package.json` install their dependencies at install time, and
`composer.lock` / `package-lock.json` pin them and carry each one's `license`
field.

The code of cms.gestalt itself is MIT — see [LICENSE](LICENSE).

## Fonts

Both families are redistributed as compiled WOFF2 in the panel and in the site
assets, so the SIL Open Font License text sits **next to the files it covers**
(clause 2: every copy carries the copyright notice and the license).

| Files | Family | Upstream | License | Copyright |
| --- | --- | --- | --- | --- |
| `panel/fonts/MartianMono-*.woff2`, `site/fonts/MartianMono-*.woff2` | Martian Mono (Light, Regular, latin + latin-ext) | [evilmartians/mono](https://github.com/evilmartians/mono) | OFL-1.1 | Copyright 2021 The Martian Mono Project Authors |
| `panel/fonts/Geist-Medium.woff2` | Geist (Medium) | [vercel/geist-font](https://github.com/vercel/geist-font) | OFL-1.1 | Copyright (c) 2023 Vercel, in collaboration with basement.studio |

License texts: `panel/fonts/ofl-martian-mono.txt`, `panel/fonts/ofl-geist.txt`,
`site/fonts/ofl-martian-mono.txt`.

Under the OFL the fonts may be used, embedded and redistributed with this
software; they may not be sold by themselves, and a modified version may not
reuse the reserved font name. FAQ: <https://scripts.sil.org/OFL>.

## Vendored JavaScript in the panel

Two libraries are committed as browser bundles because the panel has no build
step — there is no package manager at the point of delivery, so the copies ship
in the install ZIP and their license texts are reproduced below.

| File | Library | Version | License | Copyright |
| --- | --- | --- | --- | --- |
| `panel/assets/lucide.min.js` | [lucide](https://lucide.dev) icon set | 1.17.0 | ISC | Lucas Brueggemeyer (and contributors), per the bundle's own header |
| `panel/js/marked.min.js` | [marked](https://github.com/markedjs/marked) markdown parser | 15.0.12 | MIT | Christopher Jeffrey and contributors, 2011–2025 |

The bundles also carry their notice in their first lines; that line names
upstream's root `LICENSE` file, which is not part of this repository — the texts
below are that file.

### lucide — ISC

> Permission is hereby granted, free of charge, to any person obtaining a copy of
> this software and associated documentation files (the "Software"), to deal in
> the Software without restriction, including without limitation the rights to
> use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies
> of the Software, and to permit persons to whom the Software is furnished to do
> so, subject to the following conditions:
>
> The above copyright notice and this permission notice shall be included in all
> copies or substantial portions of the Software.
>
> THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
> IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
> FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
> AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
> LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
> OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
> SOFTWARE.

### marked — MIT

> Permission is hereby granted, free of charge, to any person obtaining a copy of
> this software and associated documentation files (the "Software"), to deal in
> the Software without restriction, including without limitation the rights to
> use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies
> of the Software, and to permit persons to whom the Software is furnished to do
> so, subject to the following conditions:
>
> The above copyright notice and this permission notice shall be included in all
> copies or substantial portions of the Software.
>
> THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
> IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
> FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
> AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
> LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
> OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
> SOFTWARE.

## Dependencies, for the record

No copyleft dependency is in use. Measured 2026-12-03 across the two manifests:
`composer.lock` carries only MIT and BSD-3-Clause entries; `package-lock.json`
(dev tooling only — Playwright, Jest) carries MIT, ISC, Apache-2.0, BSD-2/3,
0BSD, BlueOak-1.0.0, MIT-0, CC-BY-4.0 and one MIT-or-CC0 entry. A GPL, AGPL,
LGPL, MPL or EPL entry would break the MIT statement of this repository and is
what the audit of the manifests looks for.
