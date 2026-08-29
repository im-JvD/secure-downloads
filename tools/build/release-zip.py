#!/usr/bin/env python3
"""
Build the distributable WordPress plugin ZIP from the runtime source.

The plugin package is assembled from the contents of src/ (the runtime source)
together with the distribution-required readme.txt and LICENSE at the package root.
Development artifacts (docs/, tests/, tools/, composer.json, .git*) are never included.

The ZIP's top-level directory is `sd-lc`, so installing the archive drops a
correctly named plugin folder into wp-content/plugins/.

Usage:
  python3 tools/build/release-zip.py [repo-root] [output-file] [tag]

Examples:
  python3 tools/build/release-zip.py
  python3 tools/build/release-zip.py . dist/sd-lc.zip v1.0.0
"""

import json
import os
import re
import shutil
import sys
import tempfile
import zipfile


def get_plugin_version(main_file: str) -> str:
    if not os.path.isfile(main_file):
        return "0"
    content = open(main_file, "r", encoding="utf-8").read()
    m = re.search(r"define\(\s*['\"]SD_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)", content)
    if m:
        return m.group(1)
    m = re.search(r"^\s*\*\s*Version:\s*(\S+)", content, re.MULTILINE)
    if m:
        return m.group(1)
    return "0"


def get_config_value(config_file: str, key: str, default: str) -> str:
    if os.path.isfile(config_file):
        content = open(config_file, "r", encoding="utf-8").read()
        m = re.search(r"define\(\s*['\"]" + re.escape(key) + r"['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)", content)
        if m:
            return m.group(1)
    return default


def extract_changelog(changelog_file: str, version: str) -> str:
    if not os.path.isfile(changelog_file):
        return "See the CHANGELOG for details."
    content = open(changelog_file, "r", encoding="utf-8").read()
    lines = content.splitlines()
    in_section = False
    out = []
    for line in lines:
        m = re.match(r"^##\s*\[(\S+)\]", line)
        if m:
            in_section = (m.group(1) == version)
            continue
        if in_section and re.match(r"^##\s*\[", line):
            break
        if in_section and line.strip():
            out.append(line.strip())
    return "\n".join(out) if out else "See the CHANGELOG for details."


def build_release(root: str, out_file: str = "", tag: str = "") -> dict:
    root = os.path.abspath(root)
    src_dir = os.path.join(root, "src")
    main_file = os.path.join(src_dir, "sd-lc.php")

    if not os.path.isfile(main_file):
        raise RuntimeError(f"Main plugin source not found at: {main_file}")

    if not out_file:
        out_file = os.path.join(root, "dist", "sd-lc.zip")
    else:
        out_file = os.path.abspath(out_file)

    out_dir = os.path.dirname(out_file)
    os.makedirs(out_dir, exist_ok=True)

    staging_dir = tempfile.mkdtemp(prefix="sd-lc-pkg-")
    plugin_stage = os.path.join(staging_dir, "sd-lc")

    try:
        # Copy runtime src tree
        shutil.copytree(src_dir, plugin_stage)

        # Copy distribution root files
        for dist_file in ["readme.txt", "LICENSE"]:
            src_f = os.path.join(root, dist_file)
            if os.path.isfile(src_f):
                shutil.copy2(src_f, os.path.join(plugin_stage, dist_file))

        # Build ZIP archive with root directory `sd-lc/`
        with zipfile.ZipFile(out_file, "w", zipfile.ZIP_DEFLATED) as zip_out:
            file_count = 0
            for dirpath, _, filenames in os.walk(plugin_stage):
                for filename in filenames:
                    abs_path = os.path.join(dirpath, filename)
                    rel_to_stage = os.path.relpath(abs_path, staging_dir)
                    zip_out.write(abs_path, arcname=rel_to_stage)
                    file_count += 1

        manifest_file = None
        if tag:
            version = get_plugin_version(main_file)
            config_file = os.path.join(src_dir, "includes", "config.php")
            owner = get_config_value(config_file, "SD_REPO_OWNER", "im-JvD")
            slug = get_config_value(config_file, "SD_REPO_SLUG", "secure-downloads")
            changelog_text = extract_changelog(os.path.join(root, "CHANGELOG.md"), version)

            manifest_data = {
                "version": version,
                "download_url": f"https://github.com/{owner}/{slug}/releases/download/{tag}/sd-lc.zip",
                "changelog": changelog_text,
                "tested": "7.1",
                "requires": "6.0",
                "requires_php": "8.2",
            }

            manifest_file = os.path.join(out_dir, "update.json")
            with open(manifest_file, "w", encoding="utf-8") as mf:
                json.dump(manifest_data, mf, indent=2, ensure_ascii=False)
                mf.write("\n")

        return {
            "zip": out_file,
            "count": file_count,
            "manifest": manifest_file,
        }
    finally:
        shutil.rmtree(staging_dir, ignore_errors=True)


if __name__ == "__main__":
    repo_root = sys.argv[1] if len(sys.argv) > 1 else os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    out_path = sys.argv[2] if len(sys.argv) > 2 else ""
    release_tag = sys.argv[3] if len(sys.argv) > 3 else ""

    try:
        res = build_release(repo_root, out_path, release_tag)
        if res["manifest"]:
            print(f"Wrote update manifest: {res['manifest']}")
        print(f"Built {res['zip']} with {res['count']} files (package top-level folder: sd-lc/).")
    except Exception as e:
        sys.stderr.write(f"ERROR: {e}\n")
        sys.exit(1)
