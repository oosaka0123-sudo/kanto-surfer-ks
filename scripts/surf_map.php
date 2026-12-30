<?php
declare(strict_types=1);

/**
 * 関東サーフマップ（トップページ専用）。代表9地点を地図から選び、波予報・ガイドへ進む。
 *
 * 点の位置は config/representative-spots.json の緯度経度から計算する（手入力しない）。
 * 県の形は国土地理院「地球地図日本」行政界（polbnda_jpn, 2016年公開）を次で加工した固定データ:
 *   mapshaper polbnda_jpn.shp -clip bbox=139.25,34.80,141.05,36.45 -dissolve nam \
 *     -simplify 25% keep-shapes weighted -filter-islands min-area=1.5km2
 * を surfMapProject() と同じ式で viewBox 座標へ変換。出典の表記は地図の下に必ず残す。
 */
const SURF_MAP_WIDTH = 390;
const SURF_MAP_HEIGHT = 466;

/** @return array{0: float, 1: float} viewBox 座標 */
function surfMapProject(float $latitude, float $longitude): array
{
    $perLongitude = SURF_MAP_WIDTH / (141.05 - 139.25);
    $perLatitude = $perLongitude / cos(deg2rad(35.6));
    return [round(($longitude - 139.25) * $perLongitude, 1), round((36.45 - $latitude) * $perLatitude, 1)];
}

/** 県ごとの形（viewBox 座標）。 */
function surfMapLand(): array
{
    return [
        '茨城' => 'M256.2 0L254.3 0L251.5 0L250.9 0L246.5 0L206.8 0L206.3 4.6L206.4 8L202.6 13.8L196.3 13.7L193.8 9.6L190.8 9.4L186.4 11.3L186.6 13.6L184.4 14.2L181.7 13.8L179.6 12.4L176.9 12.3L177.5 16.3L175.7 18.4L171.5 19.9L169.9 19.2L166.1 19.7L163 21.8L158 21.2L156.7 19.1L155 22.9L154.8 26.4L150.6 27.1L145.6 29L143.7 30.6L142.9 39.8L141.5 40.3L138.9 37.4L136.2 36.1L133.1 35.9L129.7 37L126.8 41.7L128.1 46.5L126.6 48.3L123.9 56L116 59.2L109.9 62L103.4 66.2L103.4 65L99 63.8L95.1 66L94.9 66.7L96.3 69.2L95.6 73.9L98.2 81.2L99.7 83.7L100.8 86.8L103.4 91.3L104 96.5L107.6 96.7L110.7 98.2L112.7 98.3L114 95.7L114.3 93.8L116.3 92.2L119.4 95.4L121.5 102.3L123.5 104.6L129.1 110.7L132 112.6L136.2 118L137.4 122.9L141 126.1L144.5 127.8L146 127.7L148.2 128.3L149.1 130.1L147.8 133.3L149.3 135.8L152.1 137L155.1 139.5L157.8 140.7L161.5 144L166.2 143.7L169.1 146.3L173 148.7L175.7 149.7L179 152.7L181.8 150.8L184.8 151.7L190.1 154.3L194.3 161.1L196 161.9L198.9 161.1L207.2 156.8L208.8 156.7L212.9 158.8L215.3 158.4L221.7 153.9L225.2 154.2L229.3 156L231.3 156L235.1 153.9L238.4 150.4L239.6 148L243.9 145.9L244.6 145.7L248.9 144.1L253.6 144.9L256.7 143.4L259.7 142.5L261.8 139.6L264.5 141.3L267.4 143.9L268.8 142.5L268.1 139.1L270.1 137.8L271.1 134.1L273.3 130.9L278 135.6L286.8 140.7L290 144.9L292.3 145.7L295.2 149.2L299.4 157.5L302.9 158.4L310.3 160L315.5 163.5L318 167.2L318.7 169.6L320.6 174.2L324.3 178.1L340.3 189.3L346 189.2L347.1 188.2L345.9 188.3L342.7 185.7L330.4 167L323.7 155.8L323.2 153.4L316.1 141.3L314.2 139.7L309.2 143.4L309.8 146.6L308.7 147.4L308.6 141.3L312.8 138.7L312.9 137.7L314.4 136.5L310.1 127.7L308.4 128.2L304.9 121L297.2 103.3L295.2 98L289.5 81.9L286.4 70.7L283.9 54.2L283.8 51.7L283.7 42.2L285.7 37.7L289.8 36.7L291.2 34.6L291.4 30.3L293.7 28.1L294.4 26.2L297.2 23.4L298.3 18.3L295.6 15.9L294.6 11.9L294.7 6.3L294.8 5L298.3 5L298.4 2.3L294.3 2.6L294.3 0L280.4 0L274.7 0L259.7 0Z',
        '栃木' => 'M62.1 44.8L67.8 48.8L73.6 48.3L78 48.4L79.5 46.9L83.2 47.9L84 49.5L83.2 52.4L85 56L86.9 56.3L90.8 63.3L89.9 64.7L91.9 64.2L92.7 66.2L94.9 66.7L95.1 66L99 63.8L103.4 65L103.4 66.2L109.9 62L116 59.2L123.9 56L126.6 48.3L128.1 46.5L126.8 41.7L129.7 37L133.1 35.9L136.2 36.1L138.9 37.4L141.5 40.3L142.9 39.8L143.7 30.6L145.6 29L150.6 27.1L154.8 26.4L155 22.9L156.7 19.1L158 21.2L163 21.8L166.1 19.7L169.9 19.2L171.5 19.9L175.7 18.4L177.5 16.3L176.9 12.3L179.6 12.4L181.7 13.8L184.4 14.2L186.6 13.6L186.4 11.3L190.8 9.4L193.8 9.6L196.3 13.7L202.6 13.8L206.4 8L206.3 4.6L206.8 0L196.6 0L177.4 0L150.9 0L134.1 0L126.6 0L111.5 0L79.7 0L79.1 0L79 0L34.9 0L33.9 1.1L32.8 3.5L31.3 4.3L30.7 6.7L28.3 9.1L26.9 13.5L24.1 17.6L25.3 19.2L26.1 22.4L30.1 25.5L31.1 27.3L36.4 30.2L38.3 33.1L35.9 35.7L39.3 39.7L41.9 41.6L42 43.1L45.2 43L47.1 45.6L46.5 47.6L50.4 47.4L54.2 46.3L57 45.7L59.9 44.1Z',
        '群馬' => 'M0 11.5L0 14.3L0 14.4L0 54.6L3.2 55.2L4.9 53.5L10.2 55.1L11.6 54.5L13 57.7L15.9 58.7L16.9 56L19.5 54.7L21 52.4L23.7 52.4L27.5 54.9L28.8 56.5L30.3 58.7L36.1 61.8L42.1 67.4L44.9 69.1L48.4 69.5L52.8 68.7L53.2 68.6L59.8 68.9L66.8 66.2L70.4 65.3L73.2 63.8L76 65.2L78 67.4L81.2 70.2L81.9 68.1L86.7 67.4L86.7 63.6L89 62.7L89.9 64.7L90.8 63.3L86.9 56.3L85 56L83.2 52.4L84 49.5L83.2 47.9L79.5 46.9L78 48.4L73.6 48.3L67.8 48.8L62.1 44.8L59.9 44.1L57 45.7L54.2 46.3L50.4 47.4L46.5 47.6L47.1 45.6L45.2 43L42 43.1L41.9 41.6L39.3 39.7L35.9 35.7L38.3 33.1L36.4 30.2L31.1 27.3L30.1 25.5L26.1 22.4L25.3 19.2L24.1 17.6L26.9 13.5L28.3 9.1L30.7 6.7L31.3 4.3L32.8 3.5L33.9 1.1L34.9 0L11.1 0L3 0L0 0Z',
        '埼玉' => 'M16.9 56L15.9 58.7L13 57.7L11.6 54.5L10.2 55.1L4.9 53.5L3.2 55.2L0 54.6L0 88.4L0 97.6L0 111L0 124.3L0 140.4L0 163.3L2.5 163.5L5.4 162.7L11.2 164.1L12 167.2L14.4 168.2L14.3 169.6L16.4 174.5L17.4 174.9L21.1 174.3L26 175.6L25.6 177.5L28.5 180.1L28 180.9L30.7 183L33.4 181.4L36.1 182.2L41.3 182L47.7 180.2L50.2 178.3L53.5 178.9L53.7 178.2L58.9 176.1L63.2 171.2L64.2 173.3L62.2 175.4L63.6 178.1L62 179.8L59.3 180.7L57.7 182.4L64.5 180.2L63.8 185.2L67.8 183.4L69.5 182.7L73.4 178.9L74.6 178.9L75.2 179L77.8 181.3L81.2 180.3L81.2 178.7L84.5 174.7L86.1 173.9L88.2 173.1L96.8 173.5L97 173.6L99.6 175.3L105.1 175.9L105.7 178.4L109.1 176.8L110.6 173.8L108.5 171.2L112.2 168.5L115.4 171.3L118.3 171.7L122.5 170.8L123.7 169.2L124.6 170.1L123.5 172.6L125.1 174.9L127.6 173L129.3 174.1L131.9 174.7L134.7 174L135.8 178.3L139.5 177.8L138.4 174.2L138.9 167.9L138.3 165.2L139 160.8L140.7 155.4L138.1 147.5L135.4 143.1L132.5 138L129.9 136.4L126.9 130.8L126.4 128.2L124.7 127.1L124.8 124L122.2 120.5L122.8 118.9L122.2 113.2L122.9 111.3L120.7 108.4L116.9 103.4L115.4 101L114 95.7L112.7 98.3L110.7 98.2L107.6 96.7L104 96.5L103.4 91.3L100.8 86.8L99.7 83.7L98.2 81.2L95.6 73.9L96.3 69.2L94.9 66.7L92.7 66.2L91.9 64.2L89.9 64.7L89 62.7L86.7 63.6L86.7 67.4L81.9 68.1L81.2 70.2L78 67.4L76 65.2L73.2 63.8L70.4 65.3L66.8 66.2L59.8 68.9L53.2 68.6L52.8 68.7L48.4 69.5L44.9 69.1L42.1 67.4L36.1 61.8L30.3 58.7L28.8 56.5L27.5 54.9L23.7 52.4L21 52.4L19.5 54.7Z',
        '千葉' => 'M187.5 239.7L183.8 238.5L181.6 239.3L182.2 241.9L178.2 239.8L175.8 241.5L167.9 252.7L164.9 257.4L166.4 258.4L167.4 261.8L164.7 258.8L160.1 261.2L158.6 259.9L155.1 261.5L157 266.9L154.9 266.3L154.3 264.2L151.9 264.9L151.4 268.5L149.5 268.1L145.6 269.4L142 271.3L140.7 275L142.3 282.6L144.9 282.9L140.8 287.2L138.3 287.8L138.1 290.1L132.6 288.4L129 286.5L127.7 288.5L130.4 290.9L130.5 293.3L129.4 293.9L127.4 290.7L124.2 294.6L125.4 296.6L127.6 297.5L122.7 300.1L123.3 302.1L116.1 303.2L123.2 305.5L128.2 308L130.6 310.7L129.3 314L132.7 318L134.3 323.8L133.6 327.9L129.3 330.1L124.3 334L123.2 336.6L122.9 341.5L124 342.5L123.1 345.1L125.4 346.2L127.3 350.3L126.8 353.2L124.5 356.2L124.5 359.5L127 359.8L128.3 363.1L127.2 365.5L123.8 367.2L123.5 368.7L126.1 372.9L126.1 374.7L124.3 376.5L126.3 377.8L128.7 380L130.1 379.8L131.5 382.5L131.8 385.5L131.1 389.1L129.6 390.3L128.2 388.6L125.5 388.9L124.4 391.2L117.8 393.4L113.2 392.4L109.2 392.3L109.4 396.1L112.5 398.4L115 398.3L121.7 401.5L124.4 404.3L124.5 410.1L127.9 411.9L133.7 411.3L134.7 412.3L138 412.3L144.7 411.2L148.4 409.3L149.9 406.6L153 404.7L154.7 401.6L154.1 394.9L156.5 389.9L156.8 387L158.5 383.4L161.8 379.5L165.2 376.8L166.2 376.8L170.8 372.7L174.6 370.9L178.5 371.4L179.7 368.2L184.6 365.8L184.3 362.5L186.4 357.7L188.9 355.6L192 354L195.1 355.3L195.8 354.1L199 353.5L202.3 354.8L204.2 352.6L206.2 357.1L208.4 355.9L213.1 355.6L213.3 354L215.8 352.8L216.4 350.6L223.9 350.8L225.5 349.9L225.6 347.7L227.3 346.2L230.2 347.2L230 350.6L233.2 349L234.9 342.4L237.6 339.6L238.6 338L242.4 338.8L244.3 338.1L245.9 335.2L247.7 332.3L247.6 330.2L250.4 322.3L250.4 318.9L249.3 318.2L249.4 313.1L252.4 304.6L250 299L248.7 298.4L248.1 296.7L247.4 284.3L248.6 274.8L251.6 263.4L252.6 260.7L255.7 253.6L261.8 243.8L264.3 240.5L270.1 232.4L276.4 225.8L283.8 219.1L293.9 210.4L297.9 207.2L304.5 203L311.1 200.3L315.7 199.3L318.5 199.7L319.6 201.6L322.2 202.1L327.4 200.4L338.2 196.6L342.5 196.3L344.9 199L350 201.6L349.6 199L351.2 195L350.8 190.3L349.8 188.6L347.1 188.2L346 189.2L340.3 189.3L324.3 178.1L320.6 174.2L318.7 169.6L318 167.2L315.5 163.5L310.3 160L302.9 158.4L299.4 157.5L295.2 149.2L292.3 145.7L290 144.9L286.8 140.7L278 135.6L273.3 130.9L271.1 134.1L270.1 137.8L268.1 139.1L268.8 142.5L267.4 143.9L264.5 141.3L261.8 139.6L259.7 142.5L256.7 143.4L253.6 144.9L248.9 144.1L244.6 145.7L243.9 145.9L239.6 148L238.4 150.4L235.1 153.9L231.3 156L229.3 156L225.2 154.2L221.7 153.9L215.3 158.4L212.9 158.8L208.8 156.7L207.2 156.8L198.9 161.1L196 161.9L194.3 161.1L190.1 154.3L184.8 151.7L181.8 150.8L179 152.7L175.7 149.7L173 148.7L169.1 146.3L166.2 143.7L161.5 144L157.8 140.7L155.1 139.5L152.1 137L149.3 135.8L147.8 133.3L149.1 130.1L148.2 128.3L146 127.7L144.5 127.8L141 126.1L137.4 122.9L136.2 118L132 112.6L129.1 110.7L123.5 104.6L121.5 102.3L119.4 95.4L116.3 92.2L114.3 93.8L114 95.7L115.4 101L116.9 103.4L120.7 108.4L122.9 111.3L122.2 113.2L122.8 118.9L122.2 120.5L124.8 124L124.7 127.1L126.4 128.2L126.9 130.8L129.9 136.4L132.5 138L135.4 143.1L138.1 147.5L140.7 155.4L139 160.8L138.3 165.2L138.9 167.9L138.4 174.2L139.5 177.8L139.4 179L136.6 180.9L136.7 182.6L138.7 186.3L138.8 186.4L140.8 188.2L140.2 192.7L144.3 197.8L144.9 200.4L142.1 204.2L138.5 205L137.8 207.6L138 212.1L137 214.8L135 216.2L134.9 219.7L138.3 220.7L140.3 222L149.4 215.5L144.8 211.7L148 208.7L152.4 207.4L154.5 204.8L158.8 204.7L159.5 209.5L162.9 209L163.1 210.6L159.6 210.5L159.8 211.9L165.5 211.2L166.8 212.5L180.7 227.4L181.3 226L179.4 223.7L180.5 222.8L183.9 226.1L184.9 230.1L180.2 229.6L181.2 234.7L182.3 236.9Z',
        '東京' => 'M116.9 211.3L117.5 212.4L114.1 215.3L118.9 220.7L119.2 216.9L120.6 215.7L126.7 214.7L129 215L132.9 216.3L135 216.2L137 214.8L138 212.1L137.8 207.6L138.5 205L142.1 204.2L144.9 200.4L144.3 197.8L140.2 192.7L140.8 188.2L138.8 186.4L138.7 186.3L136.7 182.6L136.6 180.9L139.4 179L139.5 177.8L135.8 178.3L134.7 174L131.9 174.7L129.3 174.1L127.6 173L125.1 174.9L123.5 172.6L124.6 170.1L123.7 169.2L122.5 170.8L118.3 171.7L115.4 171.3L112.2 168.5L108.5 171.2L110.6 173.8L109.1 176.8L105.7 178.4L105.1 175.9L99.6 175.3L97 173.6L96.8 173.5L88.2 173.1L86.1 173.9L84.5 174.7L81.2 178.7L81.2 180.3L77.8 181.3L75.2 179L74.6 178.9L73.4 178.9L69.5 182.7L67.8 183.4L63.8 185.2L64.5 180.2L57.7 182.4L59.3 180.7L62 179.8L63.6 178.1L62.2 175.4L64.2 173.3L63.2 171.2L58.9 176.1L53.7 178.2L53.5 178.9L50.2 178.3L47.7 180.2L41.3 182L36.1 182.2L33.4 181.4L30.7 183L28 180.9L28.5 180.1L25.6 177.5L26 175.6L21.1 174.3L17.4 174.9L16.4 174.5L14.3 169.6L14.4 168.2L12 167.2L11.2 164.1L5.4 162.7L2.5 163.5L0 163.3L0 182.4L0 190.2L0 196.8L0 225.6L3.2 225.9L4.1 224L7 223L10.9 224.9L19.8 225.2L24.5 226.8L28.1 229.2L32.2 230.7L34.1 232.9L36.2 236.7L38.4 239.2L45.1 245.7L44.5 247.8L45.8 247.9L47.2 252.6L50.9 252.1L49.3 249.9L51.2 247.6L51.3 243.7L49.9 241.4L49.9 237.8L47.7 237L47.6 234.6L49.2 231.4L52 230.7L50.5 234.1L51.9 236.8L55.7 233L52.7 230.7L50.4 227.9L47.9 226L46.6 224.1L44 225.2L43.2 223.4L46.4 220L49 221.5L49.2 223L52.1 225.3L54.1 224.8L53.1 221.8L57.3 219.9L59.3 217.7L59.7 215.1L67.6 217.8L68.4 219.3L73.7 221.6L80 222.9L87.8 229.1L90.5 230.1L92.8 236.3L98 238.8L97 241.6L98.2 243.4L101.4 243L103.4 241.6L106.4 241L110 241.4L117 246L121.1 242.9L116 234.4L112.9 234.8L111.2 237L109.7 234.6L108.1 230.1L107.1 229.3L107.7 228.6L107.9 226.3L108.5 224.9L108.4 219.9L110.4 216.5L111.5 211.6L113.3 214.2ZM112.4 219.4L113.4 221.1L116.4 225.9L117.6 224L115.1 220.1L115.2 218.5ZM108.2 229.5L109.6 232.6L115.5 232.6L113.3 227.7L109 221.8L108.7 225.2L108.1 226.3ZM126.9 223.2L127.5 222.7L127.7 218.2L124.9 218.5L125.1 221.2ZM117.3 228.1L123.3 224.2L121.5 223L119 224.7ZM122 229.3L125 227.3L123.5 224.6L120.4 226.6Z',
        '神奈川' => 'M50.5 234.1L52 230.7L49.2 231.4L47.6 234.6L47.7 237L49.9 237.8L49.9 241.4L51.3 243.7L51.2 247.6L49.3 249.9L50.9 252.1L47.2 252.6L45.8 247.9L44.5 247.8L45.1 245.7L38.4 239.2L36.2 236.7L34.1 232.9L32.2 230.7L28.1 229.2L24.5 226.8L19.8 225.2L10.9 224.9L7 223L4.1 224L3.2 225.9L0 225.6L0 240.7L0 246.1L0 263.7L0 267.3L0 277.5L0 292L0 292.2L0 298.6L0 308.5L4.2 307.2L13.9 304.9L17.4 303.2L26.8 302.5L34.3 301.7L40.7 301.4L47.1 302.4L51.7 304.3L59.6 306L61.9 304.1L63.9 304.3L65.5 306.6L66.9 308.7L69.2 308.1L69.3 310.5L69.4 314.7L71.4 318.3L70.8 319L74.2 320.7L75.9 323L76.9 327L78.6 327L81.8 329L80.8 331.1L78.3 331L76.8 332.3L76.5 334.8L79.3 335.8L78.9 337.5L80.2 339.8L79.8 342.2L77.3 345.3L79 346.4L79.1 349.4L81.9 349.7L87 348.7L88.3 349.6L90.7 348.6L92.7 349.3L93.5 347.4L92.7 344.4L89.8 344.2L87.8 339.8L88.1 337.1L89.9 335L94.3 331.4L97.3 330.4L102.9 329.9L103.7 326.8L103.4 322.6L105.1 320.2L107.6 318.9L107 317.3L102.5 316.2L96.8 315.8L94.7 314.3L91.5 309.6L93.2 307.9L91.4 306.2L89.9 308.3L86.6 309.6L84.7 305.6L87.1 300.7L84.1 299.3L84.1 299.4L82.7 299.7L83.3 296.7L88.2 295.4L88.1 292.2L86.9 290.5L86.8 287L85.7 285.7L87.4 283.2L83.8 282.4L80.6 280.9L85.7 279L85 276.7L87.2 276.4L90.9 279.1L93.1 276.9L93.4 272.8L94.4 272.7L95.5 269.3L92.4 268.3L91.1 266.1L88.9 268.8L83.7 265.9L84.1 262.4L85.5 259.6L91.2 259L90.7 261.7L93.6 260.3L93.6 259L100 255.7L111.8 249.5L114.9 249.7L117.2 251.1L118.4 248.2L117 246L110 241.4L106.4 241L103.4 241.6L101.4 243L98.2 243.4L97 241.6L98 238.8L92.8 236.3L90.5 230.1L87.8 229.1L80 222.9L73.7 221.6L68.4 219.3L67.6 217.8L59.7 215.1L59.3 217.7L57.3 219.9L53.1 221.8L54.1 224.8L52.1 225.3L49.2 223L49 221.5L46.4 220L43.2 223.4L44 225.2L46.6 224.1L47.9 226L50.4 227.9L52.7 230.7L55.7 233L51.9 236.8ZM103 261.2L106.6 259.3L105 254.6L100.7 256.9L97.5 258.8L100.3 262.7ZM96.5 266.6L98.1 265.1L96.4 262.8L95.9 260.6L91.6 262.4L91.7 263.7ZM107.4 257.2L114.6 253.3L112.5 251.5L110.5 251.8L105.4 254.6Z',
    ];
}

/**
 * 地点名ボタンの配置 [左, 上, 幅]（高さは38）。線は点からボタンの一番近い辺へ引く。
 * 代表地点が変わったときは、ここに配置を足すまでビルドを止める。
 */
function surfMapLabels(): array
{
    return [
        'oarai-onuki' => [294, 6, 90],
        'kashima-hirai' => [294, 62, 90],
        'katakai' => [312, 218, 72],
        'ichinomiya' => [312, 264, 72],
        'taito' => [312, 310, 72],
        'onjuku' => [312, 356, 72],
        'kamogawa-maruki' => [168, 408, 108],
        'yuigahama' => [40, 408, 88],
        'kugenuma' => [6, 354, 50],
    ];
}

function buildSurfMap(array $spots): string
{
    $labels = surfMapLabels();
    $lines = $dots = $buttons = '';
    $percent = static fn(float $value, int $of): string => round($value / $of * 100, 2) . '%';
    foreach ($spots as $spot) {
        $slug = (string)$spot['slug'];
        if (!isset($labels[$slug])) throw new RuntimeException('Surf map label position missing: ' . $slug);
        [$left, $top, $width] = $labels[$slug];
        [$x, $y] = surfMapProject((float)$spot['latitude'], (float)$spot['longitude']);
        $toX = max($left, min($left + $width, $x));
        $toY = $y > $top && $y < $top + 38 ? $y : ($y <= $top ? $top : $top + 38);
        if ($toX !== $x && $y < $top) $toY = $top + 19; // side entry for the right-hand column
        $name = h((string)$spot['display_name']);
        $lines .= '<line data-point="' . $slug . '" x1="' . $x . '" y1="' . $y . '" x2="' . $toX . '" y2="' . $toY . '"/>';
        $dots .= '<circle data-point="' . $slug . '" cx="' . $x . '" cy="' . $y . '" r="4.6"/>';
        $buttons .= '<button type="button" data-point="' . $slug . '" aria-pressed="false" data-area="' . h((string)$spot['region']) . '" style="left:'
            . $percent($left, SURF_MAP_WIDTH) . ';top:' . $percent($top, SURF_MAP_HEIGHT) . ';width:' . $percent($width, SURF_MAP_WIDTH) . '">' . $name . '</button>';
    }
    $land = '';
    foreach (surfMapLand() as $path) $land .= '<path d="' . $path . '"/>';
    $style = surfMapStyles();
    $script = surfMapScript();
    return <<<HTML
<!-- KS-SURF-MAP:START --><section class="ks-surf-map" id="ks-surf-map" aria-labelledby="ks-surf-map-title">
  <style>{$style}</style>
  <h2 id="ks-surf-map-title">関東サーフマップ</h2>
  <p>ポイント名か地図の点をタップしてください。</p>
  <div class="ks-surf-map-card">
    <div class="ks-surf-map-canvas"><svg viewBox="0 0 390 466" aria-hidden="true" focusable="false">{$land}<g class="ks-surf-map-text"><text x="205" y="70">茨城</text><text x="205" y="262">千葉</text><text x="62" y="196">東京</text><text x="42" y="262">神奈川</text><text class="is-sea" x="345" y="142">太平洋</text><text class="is-sea" x="6" y="342">相模湾</text></g><g>{$lines}</g><circle class="ks-surf-map-pulse" r="7"/><g>{$dots}</g></svg>{$buttons}</div>
    <div class="ks-surf-map-panel"><div class="ks-surf-map-clip"><div class="ks-surf-map-info">
      <p aria-live="polite"><strong data-point-name></strong> <span data-point-area></span></p>
      <div><a data-point-link="spots">波予報を見る</a><a data-point-link="guides">ガイド</a></div>
    </div></div></div>
  </div>
  <p class="ks-surf-map-source">地図：「地球地図日本 © 国土地理院」を加工して作成。点は予報の基準地点です。</p>
  <script>{$script}</script>
</section><!-- KS-SURF-MAP:END -->

HTML;
}

function surfMapStyles(): string
{
    return <<<'CSS'

.ks-surf-map{width:min(calc(100% - 24px),560px);margin:0 auto;padding:44px 0 8px;font-family:"Yu Gothic",sans-serif}
.ks-surf-map>h2{margin:0 4px 2px;font-size:24px;line-height:1.3}
.ks-surf-map>p{margin:0 4px 14px;color:#a9c6cd;font-size:14px;line-height:1.6}
.ks-surf-map>.ks-surf-map-source{margin:10px 4px 0;font-size:12px}
.ks-surf-map-card{border:1px solid #2c5560;border-radius:16px;overflow:hidden;background:#082430}
.ks-surf-map-canvas{position:relative;aspect-ratio:390/466;container-type:inline-size}
.ks-surf-map-canvas svg{position:absolute;inset:0;width:100%;height:100%}
.ks-surf-map-canvas path{fill:#1d4d5c;stroke:#3a7484;stroke-width:.6;stroke-linejoin:round}
.ks-surf-map-text text{fill:#9dbdc6;font-size:12px}
.ks-surf-map-text .is-sea{fill:#7fa3ad}
.ks-surf-map-canvas line{stroke:#7f9da6;stroke-width:.9}
.ks-surf-map-canvas line.is-on{stroke:#ff5f45;stroke-width:2}
.ks-surf-map-canvas circle{fill:#ff5f45;stroke:#061f2b;stroke-width:1.4;cursor:pointer}
.ks-surf-map-canvas circle.is-on{fill:#fff;stroke:#ff5f45;stroke-width:3;animation:ks-surf-map-glow 1.2s ease-out infinite}
.ks-surf-map-canvas .ks-surf-map-pulse{display:none;stroke:#ffd0c6;stroke-width:1;pointer-events:none;transform-box:fill-box;transform-origin:center}
.ks-surf-map-canvas .ks-surf-map-pulse.is-lit{display:block;animation:ks-surf-map-pulse 1.2s ease-out infinite}
@keyframes ks-surf-map-pulse{0%{transform:scale(.7);opacity:.85}75%,100%{transform:scale(3);opacity:0}}
@keyframes ks-surf-map-glow{0%{fill:#fff;stroke:#ffc2b5}60%,100%{fill:#ffe3dc;stroke:#ff5f45}}
.ks-surf-map-canvas button{position:absolute;height:8.2%;margin:0;padding:0;border:1px solid #4a717c;border-radius:9px;background:#0a2a36;color:#f5efe6;font:500 14px/1 "Yu Gothic",sans-serif;font-size:clamp(12px,3.6cqw,20px);white-space:nowrap;cursor:pointer}
.ks-surf-map-canvas button::after{content:"";position:absolute;inset:-4px 0}
.ks-surf-map-canvas button.is-on{background:#4b2a2e;border:2px solid #ff5f45;font-weight:700}
.ks-surf-map button:focus-visible,.ks-surf-map a:focus-visible{outline:3px solid #ffb3a3;outline-offset:2px}
.ks-surf-map-panel{display:grid;grid-template-rows:0fr;visibility:hidden;scroll-margin-bottom:16px;transition:grid-template-rows .3s ease,visibility .3s}
.ks-surf-map-panel.is-open{grid-template-rows:1fr;visibility:visible}
.ks-surf-map-clip{min-height:0;overflow:hidden}
.ks-surf-map-info{border-top:1px solid #2c5560;padding:16px 18px 20px}
.ks-surf-map-info p{margin:0 0 14px;color:#a9c6cd;font-size:14px;line-height:1.4}
.ks-surf-map-info strong{margin-right:4px;color:#f5efe6;font-size:24px}
.ks-surf-map-info div{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.ks-surf-map-info a{display:grid;place-items:center;min-height:48px;border:1px solid #ff8d78;border-radius:10px;color:#ffb3a3;font-size:16px;font-weight:700;text-decoration:none}
.ks-surf-map-info a:first-child{background:#a83420;border-color:#a83420;color:#fff}
@media(prefers-reduced-motion:reduce){.ks-surf-map-panel{transition:none}.ks-surf-map-canvas circle.is-on,.ks-surf-map-canvas .ks-surf-map-pulse.is-lit{animation:none}.ks-surf-map-canvas .ks-surf-map-pulse.is-lit{opacity:.35;transform:scale(1.5)}}

CSS;
}

function surfMapScript(): string
{
    return <<<'JS'

(()=>{
  const map=document.getElementById('ks-surf-map');if(!map)return;
  const panel=map.querySelector('.ks-surf-map-panel'),pulse=map.querySelector('.ks-surf-map-pulse'),calm=matchMedia('(prefers-reduced-motion: reduce)');
  let current='',timer=0;
  map.addEventListener('click',event=>{
    const hit=event.target.closest('[data-point]');if(!hit)return;
    const slug=current=hit.dataset.point===current?'':hit.dataset.point;
    map.querySelectorAll('[data-point]').forEach(el=>{
      const on=el.dataset.point===slug;
      el.classList.toggle('is-on',on);
      if(el.tagName==='BUTTON')el.setAttribute('aria-pressed',String(on));
      else if(on)el.parentNode.append(el);
    });
    clearTimeout(timer);
    panel.classList.toggle('is-open',slug!=='');
    pulse.classList.remove('is-lit');
    if(!slug)return;
    const dot=map.querySelector('circle.is-on'),button=map.querySelector('button.is-on');
    pulse.setAttribute('cx',dot.getAttribute('cx'));pulse.setAttribute('cy',dot.getAttribute('cy'));
    pulse.getBoundingClientRect(); // restart the pulse in step with the dot
    pulse.classList.add('is-lit');
    map.querySelector('[data-point-name]').textContent=button.textContent;
    map.querySelector('[data-point-area]').textContent=button.dataset.area;
    map.querySelectorAll('[data-point-link]').forEach(a=>a.setAttribute('href','/'+a.dataset.pointLink+'/'+slug+'/'));
    // Once open, scroll only as far as needed when the panel is below the screen.
    timer=setTimeout(()=>panel.scrollIntoView({block:'nearest',behavior:calm.matches?'auto':'smooth'}),calm.matches?0:320);
  });
})();

JS;
}
