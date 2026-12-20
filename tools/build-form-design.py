"""Build scoped form design protection. Python 3 standard library only.

Run from any directory: python tools/build-form-design.py [--check]
The original CSS remains authoritative and is still loaded for fallbacks,
custom properties, animations, previews and third-party integration surfaces.
"""
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[1]
SOURCES = ('frontend.css', 'registration-fields.css', 'contact-form.css', 'account.css', 'date-picker.css', 'account-security.css')
SCOPE = ':where([data-hmdia-form-design],[data-hmdia-form-design] *):not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *))'
LAYERS = 'hmdia-form-state, hmdia-form-important, hmdia-form-normal, hmdia-form-foundation'


def delimiter(text, start, chars):
    """Find a top-level delimiter, respecting strings, comments and functions."""
    stack = []
    i = start
    while i < len(text):
        c = text[i]
        if text.startswith('/*', i):
            end = text.find('*/', i + 2)
            if end < 0:
                raise ValueError('Unterminated CSS comment')
            i = end + 2
            continue
        if c in ('"', "'"):
            quote = c
            i += 1
            while i < len(text) and text[i] != quote:
                i += 2 if text[i] == '\\' else 1
            if i >= len(text):
                raise ValueError('Unterminated CSS string')
        elif c == '\\':
            i += 2
            continue
        elif not stack and c in chars:
            return i
        elif c in '([{':
            stack.append({'(': ')', '[': ']', '{': '}'}[c])
        elif c in ')]}':
            if not stack or stack.pop() != c:
                raise ValueError('Unbalanced CSS block')
        i += 1
    if stack:
        raise ValueError('Unterminated CSS block')
    return len(text)


def split_top(text, separator):
    start = 0
    while start < len(text):
        end = delimiter(text, start, separator)
        yield text[start:end].strip()
        start = end + 1


def scoped(selector):
    # Qualify the element being styled, before its pseudo-element. :where()
    # preserves the original relative selector specificity inside each layer.
    i = 0
    while i < len(selector):
        i = delimiter(selector, i, ':')
        if i == len(selector):
            break
        if re.match(r'::|:(?:before|after|first-line|first-letter)\b', selector[i:]):
            return selector[:i] + SCOPE + selector[i:]
        i += 1
    return selector + SCOPE


def priority_source(css):
    """Read build directives in CSS comments, leaving quoted CSS values alone."""
    tokens = r"""'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|/\*.*?\*/|\\."""
    pieces = []
    start = 0
    runtime = False
    for match in re.finditer(tokens, css, re.S):
        token = match.group()
        if not token.startswith('/*'):
            continue
        comment = token[2:-2].strip()
        if not comment.startswith('form-priority:'):
            continue
        if not runtime:
            pieces.append(css[start:match.start()])
        directive = comment[len('form-priority:'):].strip()
        if directive == 'runtime' and not runtime:
            runtime = True
        elif directive == 'end' and runtime:
            runtime = False
        elif directive.startswith('only ') and not runtime:
            pieces.append(directive[len('only '):])
        else:
            raise ValueError('Unexpected form-priority directive: ' + directive)
        start = match.end()
    if runtime:
        raise ValueError('Missing form-priority:end')
    pieces.append(css[start:])
    return ''.join(pieces)


def compile_rules(css, important):
    result = []
    pos = 0
    while pos < len(css):
        end = delimiter(css, pos, '{;')
        header = re.sub(r'/\*.*?\*/', '', css[pos:end], flags=re.S).strip()
        if end == len(css):
            if header:
                raise ValueError('Unexpected CSS tail: ' + header[:60])
            break
        if css[end] == ';':
            # Imports remain in the original stylesheet; never duplicate them.
            if not header.startswith('@import'):
                raise ValueError('Unexpected CSS statement: ' + header)
            pos = end + 1
            continue
        close = delimiter(css, end + 1, '}')
        if close == len(css):
            raise ValueError('Unclosed CSS rule')
        body = css[end + 1:close]
        pos = close + 1
        if header.startswith('@'):
            # The source stylesheet already supplies this high-priority state layer.
            # Duplicating it in either generated design layer changes its cascade.
            if re.fullmatch(r'@layer\s+hmdia-form-state', header):
                continue
            if header.startswith(('@media', '@container', '@supports')):
                inner = compile_rules(body, important)
                if inner:
                    result.append(header + ' {\n' + inner + '\n}')
            elif not re.match(r'@(?:-webkit-)?keyframes\b', header):
                raise ValueError('Unsupported CSS at-rule: ' + header)
            continue
        declarations = []
        for declaration in split_top(body, ';'):
            declaration = re.sub(r'/\*.*?\*/', '', declaration, flags=re.S).strip()
            if not declaration:
                continue
            colon = delimiter(declaration, 0, ':')
            if colon == len(declaration):
                raise ValueError('Invalid declaration: ' + declaration)
            name, value = declaration[:colon].strip(), declaration[colon + 1:].strip()
            was_important = bool(re.search(r'!\s*important\s*$', value, re.I))
            # Inline design variables and animation keyframes must keep working.
            if name.startswith(('--', 'animation', '-webkit-animation', 'transition', '-webkit-transition')):
                continue
            # Popup positioning is calculated by frontend.js on resize/open.
            if '.ui-woo-popup-close' in header and name in ('left', 'right'):
                continue
            if was_important != important:
                continue
            value = re.sub(r'!\s*important\s*$', '', value, flags=re.I).strip()
            declarations.append('  ' + name + ': ' + value + ' !important;')
        if declarations:
            selectors = ',\n'.join(scoped(s) for s in split_top(header, ','))
            result.append(selectors + ' {\n' + '\n'.join(declarations) + '\n}')
    return '\n'.join(result)


def build():
    css = '''/* Generated by tools/build-form-design.py. Do not edit this file directly.
 * Scoped important cascade layers protect HMDIA-owned form designs against
 * ordinary theme/plugin rules, including unlayered !important declarations.
 * The two design layers preserve existing important/normal precedence.
 * Custom account content and CAPTCHA provider internals remain independent.
 * User-origin accessibility styles and inline !important still take priority.
 */\n@layer ''' + LAYERS + ';\n'
    css += '''.elementor-widget-shortcode.hmdia-registration-form-widget {
  align-self: stretch;
  min-width: 0;
}
@layer hmdia-form-state {
  [data-hmdia-form-design][hidden],
  [data-hmdia-form-design] [hidden],
  [data-hmdia-form-design] input[type="hidden"] { display: none !important; }
}
@layer hmdia-form-foundation {
  :where([data-hmdia-form-design]) {
    font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif !important;
    font-size: 15px !important;
    font-weight: 400 !important;
    line-height: 1.5 !important;
    letter-spacing: normal !important;
    text-transform: none !important;
    text-align: start !important;
    text-shadow: none !important;
    float: none !important;
    min-width: 0 !important;
  }
  :where([data-hmdia-form-design]) :where(form,fieldset,legend,label,button,input,select,textarea,h1,h2,h3,h4,p,a):not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)) {
    font-family: inherit !important;
    letter-spacing: normal !important;
    text-transform: none !important;
    text-shadow: none !important;
    box-sizing: border-box !important;
  }
  :where([data-hmdia-form-design]) :where(form,fieldset,legend,label,button,input,select,textarea,h1,h2,h3,h4,p):not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)) {
    margin: 0 !important;
  }
  /* Group and label text must inherit the plugin foundation, not theme label
     typography. Component/design layers below retain their own saved values. */
  :where([data-hmdia-form-design]) :where(form,fieldset,legend,label):not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)) {
    font: inherit !important;
    color: inherit !important;
    text-align: inherit !important;
  }
  :where([data-hmdia-form-design]) :where(legend,label):not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)) {
    padding: 0 !important;
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
  }
  :where([data-hmdia-form-design]) :where(form,fieldset):not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)) {
    padding: 0 !important;
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    max-width: none !important;
    min-width: 0 !important;
  }
  :where([data-hmdia-form-design]) :where(span):not(:where(.dashicons,.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)) {
    font: inherit !important;
    color: inherit !important;
    line-height: inherit !important;
    letter-spacing: normal !important;
    text-transform: none !important;
    margin: 0 !important;
    padding: 0 !important;
  }
  :where([data-hmdia-form-design]) :where(input,select,textarea,button):not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)) {
    font: inherit !important;
    line-height: 1.5 !important;
    max-width: 100% !important;
    text-decoration: none !important;
    background-image: none !important;
  }
  /* Contact textareas need to honor the height set by the browser resize handle. */
  :where([data-hmdia-form-design]) :where(input,select,textarea,button):not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)):not(:where(.ui-contact-field-textarea > textarea)) {
    height: auto !important;
  }
  :where([data-hmdia-form-design]) :where(a,button,input,select,textarea):focus-visible:not(:where(.ui-account-custom-content :not([data-hmdia-form-design],.ui-account-custom-content [data-hmdia-form-design] *),.ui-captcha *)) {
    outline: 2px solid var(--ui-primary,var(--ui-account-primary,#4f46e5)) !important;
    outline-offset: 2px !important;
  }
}
'''
    sheets = {name: priority_source((ROOT / 'assets/css' / name).read_text(encoding='utf-8'))
              for name in SOURCES}
    for important, layer in ((True, 'hmdia-form-important'), (False, 'hmdia-form-normal')):
        css += '@layer ' + layer + ' {\n'
        for source, rules in sheets.items():
            css += '/* ' + source + ' */\n'
            css += compile_rules(rules, important) + '\n'
        css += '}\n'
    return css


if __name__ == '__main__':
    output = ROOT / 'assets/css/form-design-priority.css'
    content = build()
    if '--check' in sys.argv:
        if not output.exists() or output.read_text(encoding='utf-8') != content:
            raise SystemExit('Form design CSS is stale; run tools/build-form-design.py')
        print('Form design CSS is current.')
    else:
        output.write_text(content, encoding='utf-8', newline='\n')
        print('Built ' + output.name)
