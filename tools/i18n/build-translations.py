#!/usr/bin/env python3
"""
Build the plugin POT, PO and MO language files from the source catalogue.
Python toolchain matching tools/i18n/build-translations.php and extract-pot.php.
"""

import os
import sys
import re
import struct
from datetime import datetime, timezone


def get_repo_root():
    return os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))


def get_plugin_version(root):
    file = os.path.join(root, 'src', 'sd-lc.php')
    if not os.path.isfile(file):
        return '0'
    src = open(file, 'r', encoding='utf-8').read()
    m = re.search(r"define\(\s*['\"]SD_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)", src)
    if m:
        return m.group(1)
    m = re.search(r"^\s*\*\s*Version:\s*(\S+)", src, re.MULTILINE)
    if m:
        return m.group(1)
    return '0'


def get_config_value(root, key, default):
    cfg_file = os.path.join(root, 'src', 'includes', 'config.php')
    if os.path.isfile(cfg_file):
        content = open(cfg_file, 'r', encoding='utf-8').read()
        m = re.search(r"define\(\s*['\"]" + re.escape(key) + r"['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)", content)
        if m:
            return m.group(1)
    return default


def get_source_files(root):
    base = os.path.join(root, 'src')
    res = []
    for dirpath, _, filenames in os.walk(base):
        for f in filenames:
            if f.lower().endswith('.php'):
                rel = os.path.relpath(os.path.join(dirpath, f), base)
                res.append('src/' + rel.replace('\\', '/'))
    res.sort()
    return res


def matching_paren(src, start):
    depth = 1
    in_string = False
    l = len(src)
    i = start
    while i < l:
        c = src[i]
        if in_string:
            if c == '\\':
                i += 2
                continue
            if c == "'":
                in_string = False
            i += 1
            continue
        if c == "'":
            in_string = True
            i += 1
            continue
        if c == '(':
            depth += 1
        elif c == ')':
            depth -= 1
            if depth == 0:
                return i
        i += 1
    return l


def split_args(args_str):
    parts = []
    depth = 0
    in_string = False
    current = []
    l = len(args_str)
    i = 0
    while i < l:
        c = args_str[i]
        if in_string:
            current.append(c)
            if c == '\\' and i + 1 < l:
                current.append(args_str[i + 1])
                i += 2
                continue
            if c == "'":
                in_string = False
            i += 1
            continue
        if c == "'":
            in_string = True
            current.append(c)
            i += 1
            continue
        if c == '(':
            depth += 1
        elif c == ')':
            depth -= 1
        if c == ',' and depth == 0:
            parts.append(''.join(current).strip())
            current = []
            i += 1
            continue
        current.append(c)
        i += 1
    if current and ''.join(current).strip():
        parts.append(''.join(current).strip())
    return parts


def decode_literal(expr):
    expr = expr.strip()
    if len(expr) < 2 or expr[0] != "'" or expr[-1] != "'":
        return None
    body = expr[1:-1]
    body = body.replace("\\'", "'").replace("\\\\", "\\")
    return body


def translators_comment(lines, line_no):
    for i in range(line_no - 2, max(-1, line_no - 5), -1):
        if i < 0 or i >= len(lines):
            continue
        line = lines[i].strip()
        if not line:
            return None
        m = re.search(r'/\*\s*translators:\s*(.+?)\s*\*/\s*$', line)
        if m:
            return m.group(1).strip()
        m = re.search(r'//\s*translators:\s*(.+?)\s*$', line)
        if m:
            return m.group(1).strip()
        if line.endswith('*/') or '/*' in line:
            continue
        if '(' not in line and ';' not in line:
            continue
        return None
    return None


def extract_file(path, src):
    pattern = re.compile(
        r'(?<![a-zA-Z0-9_])(__|_e|_x|_ex|esc_html__|esc_attr__|esc_html_e|esc_attr_e|esc_html_x|esc_attr_x)\s*\('
    )
    with_ctx = {'_x', '_ex', 'esc_html_x', 'esc_attr_x'}
    entries = {}
    lines = src.split('\n')

    for m in pattern.finditer(src):
        func = m.group(1)
        call_at = m.start()
        args_from = call_at + len(m.group(0))
        close_at = matching_paren(src, args_from)
        args_raw = src[args_from:close_at]

        inline_comments = []
        for cm in re.finditer(r'/\*\s*translators:\s*(.+?)\s*\*/', args_raw, re.DOTALL):
            inline_comments.append(re.sub(r'\s+', ' ', cm.group(1)).strip())

        args_cleaned = re.sub(r'/\*.*?\*/', '', args_raw, flags=re.DOTALL)
        args = split_args(args_cleaned)
        if len(args) < 2:
            continue

        msgid = decode_literal(args[0])
        if not msgid:
            continue

        context = None
        dom_pos = 2 if func in with_ctx else 1
        domain = decode_literal(args[dom_pos]) if dom_pos < len(args) else None
        if func in with_ctx and len(args) > 1:
            context = decode_literal(args[1])

        if domain != 'secure-downloads':
            continue

        line_no = src.count('\n', 0, call_at) + 1
        key = (context + '\x04' if context is not None else '') + msgid

        if key not in entries:
            entries[key] = {
                'msgid': msgid,
                'context': context,
                'locations': {},
                'comments': {},
            }

        entries[key]['locations'][f"{path}:{line_no}"] = True
        comment = translators_comment(lines, line_no)
        if comment:
            entries[key]['comments'][comment] = True
        for ic in inline_comments:
            entries[key]['comments'][ic] = True

    for k in entries:
        entries[k]['locations'] = list(entries[k]['locations'].keys())
        entries[k]['comments'] = list(entries[k]['comments'].keys())
    return entries


def extract_all(root):
    all_entries = {}
    for path in get_source_files(root):
        with open(os.path.join(root, path), 'r', encoding='utf-8') as f:
            src = f.read()
        f_entries = extract_file(path, src)
        for k, entry in f_entries.items():
            if k not in all_entries:
                all_entries[k] = entry
            else:
                for loc in entry['locations']:
                    if loc not in all_entries[k]['locations']:
                        all_entries[k]['locations'].append(loc)
                for com in entry['comments']:
                    if com not in all_entries[k]['comments']:
                        all_entries[k]['comments'].append(com)
    # strcmp sort matching PHP strcmp
    def strcmp_key(s):
        return s.encode('utf-8')

    sorted_keys = sorted(all_entries.keys(), key=strcmp_key)
    return {k: all_entries[k] for k in sorted_keys}


def po_escape(s):
    return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n').replace('\t', '\\t').replace('\r', '\\r')


def has_printf(msgid):
    return bool(re.search(r'%(\d+\$)?[sdfu]', msgid))


def render_pot(entries, root, version):
    now_utc = datetime.now(timezone.utc).strftime('%Y-%m-%d %H:%M:%S+0000')
    year = datetime.now(timezone.utc).strftime('%Y')
    author = get_config_value(root, 'SD_PLUGIN_AUTHOR', 'im-JvD')
    display_name = get_config_value(root, 'SD_PLUGIN_DISPLAY_NAME', 'SD - Link Creator')
    repo_owner = get_config_value(root, 'SD_REPO_OWNER', 'im-JvD')
    repo_slug = get_config_value(root, 'SD_REPO_SLUG', 'secure-downloads')
    support_url = f'https://github.com/{repo_owner}/{repo_slug}/issues'

    out = f'# Copyright (C) {year} {author}\n'
    out += f'# This file is distributed under the same license as the {display_name} package.\n'
    out += 'msgid ""\nmsgstr ""\n'
    out += f'"Project-Id-Version: {display_name} {po_escape(version)}\\n"\n'
    out += f'"Report-Msgid-Bugs-To: {support_url}\\n"\n'
    out += f'"POT-Creation-Date: {now_utc}\\n"\n'
    out += '"MIME-Version: 1.0\\n"\n'
    out += '"Content-Type: text/plain; charset=UTF-8\\n"\n'
    out += '"Content-Transfer-Encoding: 8bit\\n"\n'
    out += '"X-Generator: secure-downloads tools/i18n\\n"\n'
    out += '"X-Domain: secure-downloads\\n"\n\n'

    for entry in entries.values():
        for com in entry['comments']:
            out += f'#. {com}\n'
        out += '#: ' + ' '.join(entry['locations']) + '\n'
        if has_printf(entry['msgid']):
            out += '#, php-format\n'
        if entry['context'] is not None:
            out += f'msgctxt "{po_escape(entry["context"])}"\n'
        out += f'msgid "{po_escape(entry["msgid"])}"\n'
        out += 'msgstr ""\n\n'

    return out


def render_po(entries, tmap, locale, root, version):
    now_utc = datetime.now(timezone.utc).strftime('%Y-%m-%d %H:%M:%S+0000')
    display_name = get_config_value(root, 'SD_PLUGIN_DISPLAY_NAME', 'SD - Link Creator')
    repo_owner = get_config_value(root, 'SD_REPO_OWNER', 'im-JvD')
    repo_slug = get_config_value(root, 'SD_REPO_SLUG', 'secure-downloads')
    support_url = f'https://github.com/{repo_owner}/{repo_slug}/issues'

    plural = 'nplurals=1; plural=0;' if locale == 'fa_IR' else 'nplurals=2; plural=(n != 1);'

    out = f'# {display_name} translation — {locale}\n'
    out += '# Generated by tools/i18n/build-translations.php; do not edit by hand.\n'
    out += 'msgid ""\nmsgstr ""\n'
    out += f'"Project-Id-Version: {display_name} {po_escape(version)}\\n"\n'
    out += f'"Report-Msgid-Bugs-To: {support_url}\\n"\n'
    out += f'"POT-Creation-Date: {now_utc}\\n"\n'
    out += f'"PO-Revision-Date: {now_utc}\\n"\n'
    out += f'"Language: {locale}\\n"\n'
    out += '"MIME-Version: 1.0\\n"\n'
    out += '"Content-Type: text/plain; charset=UTF-8\\n"\n'
    out += '"Content-Transfer-Encoding: 8bit\\n"\n'
    out += f'"Plural-Forms: {plural}\\n"\n'
    out += '"X-Generator: secure-downloads tools/i18n\\n"\n\n'

    for k, entry in entries.items():
        for com in entry['comments']:
            out += f'#. {com}\n'
        out += '#: ' + ' '.join(entry['locations']) + '\n'
        if has_printf(entry['msgid']):
            out += '#, php-format\n'
        if entry['context'] is not None:
            out += f'msgctxt "{po_escape(entry["context"])}"\n'
        msgstr = tmap.get(k, '')
        out += f'msgid "{po_escape(entry["msgid"])}"\n'
        out += f'msgstr "{po_escape(msgstr)}"\n\n'

    return out


def compile_mo(entries, tmap, headers):
    header_string = ''.join(f'{k}: {v}\n' for k, v in headers.items())
    pairs = {'': header_string}
    for k, entry in entries.items():
        msgid = (entry['context'] + '\x04' + entry['msgid']) if entry['context'] is not None else entry['msgid']
        pairs[msgid] = str(tmap.get(k, ''))

    # Sort strings matching PHP ksort($pairs, SORT_STRING)
    sorted_msgids = sorted(pairs.keys(), key=lambda s: s.encode('utf-8'))
    strings = sorted_msgids
    trans = [pairs[s] for s in strings]

    count = len(strings)
    ids_offset = 28
    trs_offset = ids_offset + (count * 8)
    strs_offset = trs_offset + (count * 8)

    original_table = bytearray()
    translation_table = bytearray()
    blob = bytearray()
    current = strs_offset

    for s in strings:
        s_bytes = s.encode('utf-8')
        s_len = len(s_bytes)
        original_table.extend(struct.pack('<II', s_len, current))
        blob.extend(s_bytes + b'\x00')
        current += s_len + 1

    for t in trans:
        t_bytes = t.encode('utf-8')
        t_len = len(t_bytes)
        translation_table.extend(struct.pack('<II', t_len, current))
        blob.extend(t_bytes + b'\x00')
        current += t_len + 1

    header = struct.pack(
        '<IIIIIII',
        0x950412DE,  # Magic
        0,           # Revision
        count,
        ids_offset,
        trs_offset,
        0,           # Hash table size
        0,           # Hash table offset
    )

    return bytes(header + original_table + translation_table + blob)


def load_en_map(filepath):
    with open(filepath, 'r', encoding='utf-8') as f:
        content = f.read()

    pattern = re.compile(r"(['\"])((?:\\.|(?!\1).)*)\1\s*=>\s*(['\"])((?:\\.|(?!\3).)*)\3", re.MULTILINE)
    en_map = {}
    for m in pattern.finditer(content):
        q1, k_raw, q2, v_raw = m.groups()
        if q1 == '"':
            k = k_raw.encode('latin1', 'backslashreplace').decode('unicode_escape')
        else:
            k = k_raw.replace("\\'", "'").replace("\\\\", "\\")
        if q2 == '"':
            v = v_raw.encode('latin1', 'backslashreplace').decode('unicode_escape')
        else:
            v = v_raw.replace("\\'", "'").replace("\\\\", "\\")
        en_map[k] = v
    return en_map


def main():
    root = sys.argv[1] if len(sys.argv) > 1 else get_repo_root()
    root = os.path.abspath(root)
    version = get_plugin_version(root)
    display_name = get_config_value(root, 'SD_PLUGIN_DISPLAY_NAME', 'SD - Link Creator')
    repo_owner = get_config_value(root, 'SD_REPO_OWNER', 'im-JvD')
    repo_slug = get_config_value(root, 'SD_REPO_SLUG', 'secure-downloads')
    support_url = f'https://github.com/{repo_owner}/{repo_slug}/issues'

    entries = extract_all(root)
    en_map = load_en_map(os.path.join(root, 'tools', 'i18n', 'translations-en.php'))

    # fa_IR identity
    fa_map = {k: v['msgid'] for k, v in entries.items()}

    # Check missing en
    missing = []
    bad_format = []
    for k, entry in entries.items():
        msgstr = en_map.get(k)
        if not msgstr:
            missing.append(k)
            continue
        if has_printf(entry['msgid']):
            src_ph = re.findall(r'%(\d+\$)?[sdfu]', entry['msgid'])
            dst_ph = re.findall(r'%(\d+\$)?[sdfu]', msgstr)
            if src_ph != dst_ph:
                bad_format.append(k)

    if missing or bad_format:
        for m in missing:
            sys.stderr.write(f"MISSING en msgstr: {m}\n")
        for b in bad_format:
            sys.stderr.write(f"PLACEHOLDER MISMATCH: {b}\n")
        sys.exit(1)

    lang_dir = os.path.join(root, 'src', 'languages')
    os.makedirs(lang_dir, exist_ok=True)

    # 1. Write POT
    pot_content = render_pot(entries, root, version)
    with open(os.path.join(lang_dir, 'secure-downloads.pot'), 'w', encoding='utf-8') as f:
        f.write(pot_content)

    # 2. Write fa_IR.po
    fa_po = render_po(entries, fa_map, 'fa_IR', root, version)
    with open(os.path.join(lang_dir, 'secure-downloads-fa_IR.po'), 'w', encoding='utf-8') as f:
        f.write(fa_po)

    # 3. Write en_US.po
    en_po = render_po(entries, en_map, 'en_US', root, version)
    with open(os.path.join(lang_dir, 'secure-downloads-en_US.po'), 'w', encoding='utf-8') as f:
        f.write(en_po)

    common_headers = {
        'Project-Id-Version': f'{display_name} {version}',
        'Report-Msgid-Bugs-To': support_url,
        'MIME-Version': '1.0',
        'Content-Type': 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding': '8bit',
        'X-Generator': 'secure-downloads tools/i18n',
    }

    # 4. Write fa_IR.mo
    fa_headers = dict(common_headers)
    fa_headers['Language'] = 'fa_IR'
    fa_headers['Plural-Forms'] = 'nplurals=1; plural=0;'
    fa_mo = compile_mo(entries, fa_map, fa_headers)
    with open(os.path.join(lang_dir, 'secure-downloads-fa_IR.mo'), 'wb') as f:
        f.write(fa_mo)

    # 5. Write en_US.mo
    en_headers = dict(common_headers)
    en_headers['Language'] = 'en_US'
    en_headers['Plural-Forms'] = 'nplurals=2; plural=(n != 1);'
    en_mo = compile_mo(entries, en_map, en_headers)
    with open(os.path.join(lang_dir, 'secure-downloads-en_US.mo'), 'wb') as f:
        f.write(en_mo)

    print(f"Refreshed POT and built fa_IR and en_US PO/MO for {len(entries)} entries.")


if __name__ == '__main__':
    main()
