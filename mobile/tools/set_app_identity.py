#!/usr/bin/env python3
"""Rename the app: application id, display name, description, URL scheme, deep-link host.

One run changes every place the identity lives, so the buyer's app comes out under its own name:

  android/app/build.gradle                          appId (= namespace + applicationId), appLabel, deepLinkHost
  android/app/src/main/kotlin/<package path>/*.kt   the folder and the `package` line follow the id
  ios/Runner.xcodeproj/project.pbxproj              PRODUCT_BUNDLE_IDENTIFIER (app and RunnerTests)
  ios/Flutter/AppIdentity.xcconfig                  APP_DISPLAY_NAME, APP_URL_SCHEME
  ios/Runner.xcodeproj/project.pbxproj              DEVELOPMENT_TEAM (your Apple Team ID; empty until you give one)
  pubspec.yaml                                      description

usage (from tools/apply-identity.sh, or by hand):
  python tools/set_app_identity.py [--brand tools/brand/<name>] [--app-id com.acme.app] [--name "Acme"]
                                   [--description "..."] [--url-scheme acme] [--deep-link-host acme.com]
                                   [--team-id ABCDE12345]

Values come from `<brand>/identity` (lines `key: value`, same keys as the flags) and a flag wins over the file.
A value that is not given is left as it is. Running it twice with the same values changes nothing.
"""
import argparse
import os
import re
import shutil
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
KEYS = ('app-id', 'name', 'description', 'url-scheme', 'deep-link-host', 'team-id')
CHECKS = {
    'app-id': (r'^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$', 'a reverse-domain id such as com.acme.app (lower case, digits, _)'),
    'name': (r'^[^"\\$\r\n/]{1,40}$', 'up to 40 characters without a quote, backslash, $, / or a line break'),
    'description': (r'^[^"\\\r\n]{1,200}$', 'up to 200 characters without a quote, backslash or a line break'),
    'url-scheme': (r'^[a-z][a-z0-9+.\-]*$', 'a lower-case URL scheme such as acme'),
    'team-id': (r'^[A-Z0-9]{10}$', 'your 10-character Apple Team ID such as ABCDE12345'),
    'deep-link-host': (r'^[A-Za-z0-9]([A-Za-z0-9\-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9\-]*[A-Za-z0-9])?)+$', 'a host name such as acme.com'),
}


def read(path):
    with open(path, encoding='utf-8', newline='') as f:
        return f.read()


def write(path, text):
    with open(path, 'w', encoding='utf-8', newline='') as f:
        f.write(text)


def sub_once(path, pattern, repl, what):
    text = read(path)
    new, n = re.subn(pattern, lambda m: m.group(1) + repl + m.group(2), text, count=1, flags=re.M)
    if n != 1:
        sys.exit('%s: %s not found' % (path, what))
    write(path, new)


def read_identity_file(brand):
    values = {}
    path = os.path.join(brand, 'identity') if brand else None
    if not path or not os.path.isfile(path):
        return values
    for line in read(path).splitlines():
        line = line.strip()
        if not line or line.startswith('#'):
            continue
        key, sep, value = line.partition(':')
        key = key.strip()
        if not sep or key not in KEYS:
            sys.exit('%s: unknown line: %s' % (path, line))
        values[key] = value.strip()
    return values


def apply(root, values):
    for key, value in values.items():
        pattern, hint = CHECKS[key]
        if not re.match(pattern, value):
            sys.exit('--%s %r is not valid: use %s' % (key, value, hint))

    gradle = os.path.join(root, 'android', 'app', 'build.gradle')
    old_id = re.search(r'^def appId = "([^"]+)"', read(gradle), re.M)
    if not old_id:
        sys.exit('%s: `def appId = "..."` not found' % gradle)
    old_id = old_id.group(1)

    new_id = values.get('app-id')
    if new_id and new_id != old_id:
        sub_once(gradle, r'(^def appId = ")[^"]+(")', new_id, 'appId')
        move_kotlin(root, old_id, new_id)
        pbx = os.path.join(root, 'ios', 'Runner.xcodeproj', 'project.pbxproj')
        text = read(pbx)
        new_text, n = re.subn(r'(PRODUCT_BUNDLE_IDENTIFIER = )%s((?:\.RunnerTests)?;)' % re.escape(old_id),
                              lambda m: m.group(1) + new_id + m.group(2), text)
        if n == 0:
            sys.exit('%s: no PRODUCT_BUNDLE_IDENTIFIER = %s' % (pbx, old_id))
        write(pbx, new_text)

    if 'team-id' in values:
        pbx = os.path.join(root, 'ios', 'Runner.xcodeproj', 'project.pbxproj')
        text = read(pbx)
        new_text, n = re.subn(r'(DEVELOPMENT_TEAM = )[^;]*(;)', lambda m: m.group(1) + values['team-id'] + m.group(2), text)
        if n == 0:
            sys.exit('%s: no DEVELOPMENT_TEAM line' % pbx)
        write(pbx, new_text)

    if 'name' in values:
        sub_once(gradle, r'(^def appLabel = ")[^"]*(")', values['name'], 'appLabel')
    if 'deep-link-host' in values:
        sub_once(gradle, r'(^def deepLinkHost = ")[^"]*(")', values['deep-link-host'], 'deepLinkHost')

    xcconfig = os.path.join(root, 'ios', 'Flutter', 'AppIdentity.xcconfig')
    if 'name' in values:
        sub_once(xcconfig, r'(^APP_DISPLAY_NAME = )[^\r\n]*()', values['name'], 'APP_DISPLAY_NAME')
    if 'url-scheme' in values:
        sub_once(xcconfig, r'(^APP_URL_SCHEME = )[^\r\n]*()', values['url-scheme'], 'APP_URL_SCHEME')
    if 'description' in values:
        sub_once(os.path.join(root, 'pubspec.yaml'), r'(^description: ")[^"]*(")', values['description'], 'description')


def move_kotlin(root, old_id, new_id):
    base = os.path.join(root, 'android', 'app', 'src', 'main', 'kotlin')
    old_dir = os.path.join(base, *old_id.split('.'))
    new_dir = os.path.join(base, *new_id.split('.'))
    if not os.path.isdir(old_dir):
        sys.exit('%s: the Kotlin folder of %s is missing' % (base, old_id))
    os.makedirs(new_dir, exist_ok=True)
    for name in os.listdir(old_dir):
        src = os.path.join(old_dir, name)
        if not os.path.isfile(src):
            continue
        dst = os.path.join(new_dir, name)
        shutil.move(src, dst)
        if name.endswith('.kt'):
            text = read(dst)
            new, n = re.subn(r'^(package )%s(\s*)$' % re.escape(old_id), lambda m: m.group(1) + new_id + m.group(2), text, count=1, flags=re.M)
            if n != 1:
                sys.exit('%s: `package %s` not found' % (dst, old_id))
            write(dst, new)
    # drop the folders the move emptied, up to (not including) kotlin/
    d = old_dir
    while os.path.abspath(d) != os.path.abspath(base) and os.path.isdir(d) and not os.listdir(d):
        os.rmdir(d)
        d = os.path.dirname(d)


def main(argv=None, root=ROOT):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--brand')
    for key in KEYS:
        ap.add_argument('--' + key)
    args = ap.parse_args(argv)
    values = read_identity_file(args.brand)
    for key in KEYS:
        given = getattr(args, key.replace('-', '_'))
        if given is not None:
            values[key] = given
    apply(root, values)
    return values


if __name__ == '__main__':
    done = main()
    for key, value in done.items():
        print('>> identity %s -> %s' % (key, value))
