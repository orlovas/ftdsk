import logging
import os
from urllib.parse import urlsplit


def zap_tuned(zap):
    zap.spider.set_option_post_form(False)
    zap.spider.exclude_from_scan(r'.*/devices/[^/]+/revoke$')
    return zap


def zap_spider(zap, target):
    urls_file = os.environ.get('ZAP_URLS_FILE', '/zap/out/urls.txt')
    if not os.path.isfile(urls_file):
        logging.info('ZAP_URLS_FILE not found: %s', urls_file)
        return zap, target

    with open(urls_file, 'r', encoding='utf-8') as handle:
        urls = [line.strip() for line in handle if line.strip() and not line.strip().startswith('#')]

    for url in urls:
        logging.info('Seeding URL into ZAP: %s', url)
        zap.core.access_url(url=url, followredirects=True)

    return zap, target


def zap_pre_shutdown(zap):
    urls_file = os.environ.get('ZAP_URLS_FILE', '/zap/out/urls.txt')
    if not os.path.isfile(urls_file):
        return zap

    with open(urls_file, 'r', encoding='utf-8') as handle:
        urls = [line.strip() for line in handle if line.strip() and not line.strip().startswith('#')]

    for url in urls:
        path = urlsplit(url).path or '/'
        msgs = zap.core.messages(baseurl=url, start=0, count=200)
        matched = None
        for msg in msgs:
            req_line = msg.get('requestHeader', '').splitlines()[0] if msg.get('requestHeader') else ''
            if req_line.startswith(f'GET {url} ') or req_line.startswith(f'GET {path} '):
                matched = msg
                break
        if matched is None:
            raise RuntimeError(f'ZAP recorded no GET message for seeded URL: {url}')
        status_line = matched.get('responseHeader', '').splitlines()[0] if matched.get('responseHeader') else ''
        logging.info('ZAP verified %s -> %s', url, status_line)
        if ' 200 ' not in status_line:
            raise RuntimeError(f'Expected HTTP 200 for {url}, got: {status_line}')

    return zap
