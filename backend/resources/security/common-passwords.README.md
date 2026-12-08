# Common-password blocklist

`common-passwords.txt` is used only by `App\Rules\NotCommonPassword` at registration (Feature 001,
Increment 2; spec FR-049, research R13, decision OD-4). It is read locally. Nothing is downloaded at runtime,
and candidate passwords are never logged.

## Source and provenance

| Item | Value |
|---|---|
| Upstream project | SecLists, <https://github.com/danielmiessler/SecLists> |
| Pinned commit | `ceb2223e60b15733ce9c91f05338f934cc73ded2` (2026-12-07) |
| Exact source file | `Passwords/Common-Credentials/xato-net-10-million-passwords-1000000.txt` |
| Source file Git blob | `e5e73232c8f4f53edfe9c0fd699f415da8a336e3` |
| Source file SHA-256 | `424A3E03A17DF0A2BC2B3CA749D81B04E79D59CB7AEEC8876A5A3F308D0CAF51` |
| Source file size | 8,557,632 bytes, 1,000,000 lines |
| Original dataset | Mark Burnett, "Ten Million Passwords" (xato.net, February 2015) |

## Licence

- **Original dataset: public domain.** The author's release page states: "So I built a data set of ten million
  usernames and passwords that I am releasing to the public domain." It also says "this is why I have released it
  to the public domain."
  - Archived copy: <https://web.archive.org/web/20150211131735/https://xato.net/passwords/ten-million-passwords/>
  - That site's general footer licenses the blog's own written content under CC BY-SA 3.0. The dataset itself
    carries the explicit public-domain dedication quoted above.
- **SecLists compilation: MIT License.** The sorted and de-duplicated derivative in SecLists is distributed under
  the repository's MIT License, reproduced below.
  - The SecLists folder README identifies the file's origin as the xato.net dataset.

```text
MIT License

Copyright (c) 2018 Daniel Miessler

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## Filtering

The filter is a PHP script, run once and not part of the application. For each source line:

1. Only the line terminator (LF or CRLF) is removed. All other characters, including spaces, are preserved.
2. Empty lines and invalid UTF-8 are skipped. No source line was invalid UTF-8.
3. Only entries of **12–128 Unicode code points** (`mb_strlen`) are kept. Shorter or longer entries can never
   pass the registration length rule, so they can never matter.
4. Each entry is lowercased with `mb_strtolower`, the same function the rule applies to the candidate.
5. Duplicates are removed, keeping the source (frequency) order.

| Result | Value |
|---|---|
| Source lines | 1,000,000, of which 1 was empty |
| Removed: outside 12–128 code points | 953,703 |
| Removed: duplicates after lowercasing | 150 |
| **Entries kept** | **46,146** |
| Output size | 674,833 bytes (UTF-8, LF line endings, trailing newline) |
| Output SHA-256 | `463363D6BE260DEC0B2BB9CBAD7A808811CFADC55436AFB245312F3C336528A1` |

## Maintenance

- **Owner**: the BrightPath developer.
- **Reviewed**: 2026-12-07. **Re-verified**: 2026-12-08. The source was downloaded again at the pinned commit; its
  SHA-256, size and `LICENSE` matched, and re-running the filter reproduced this file byte for byte.
- **Review**: at each release.
- Before public registration, replace or supplement this list with broader compromised-password screening, by
  separate decision.
- To regenerate, repeat the filtering above against a newly pinned commit, and update every value in this file.
