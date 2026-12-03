<?php

declare(strict_types=1);

function kantoAppHead(): string
{
    return '<link rel="manifest" href="/kanto.webmanifest">'
        . '<link rel="apple-touch-icon" sizes="180x180" href="/app-icons/icon-180.png">';
}

function buildKantoAppHelp(): string
{
    return '<h2>Android（Chrome）</h2><ol><li>Chromeで関東サーファーKSのホームを開きます。</li>'
        . '<li>右上の︙から「ホーム画面に追加」または「アプリをインストール」を選びます。</li></ol>'
        . '<h2>iPhone（Safari）</h2><ol><li>Safariの共有ボタンをタップします。</li>'
        . '<li>「ホーム画面に追加」を選び、「Webアプリとして開く」が表示される場合はオンにして追加します。</li></ol>'
        . '<p>アプリストアからのダウンロードは不要です。波予報の表示にはインターネット接続が必要です。</p>'
        . '<p><a class="back-home" href="/">関東の波予報を開く</a></p>'
        . '<h2 id="guides">関東のサーフガイド</h2>'
        . buildSurfFooterLinks();
}
