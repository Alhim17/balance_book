// Cek kontras teks: node textcontrast.js <png> <dump.xml> <resource-id-suffix>
// Mencetak: bounds elemen, luminansi min/max, % pixel gelap -> bukti teks terlihat.
const fs = require('fs');
const zlib = require('zlib');

const [pngFile, xmlFile, idSuffix] = process.argv.slice(2);
const buf = fs.readFileSync(pngFile);
let off = 8, w = 0, h = 0, bitDepth = 0, colorType = 0;
const idat = [];
while (off < buf.length) {
  const len = buf.readUInt32BE(off);
  const type = buf.toString('ascii', off + 4, off + 8);
  const data = buf.subarray(off + 8, off + 8 + len);
  if (type === 'IHDR') { w = data.readUInt32BE(0); h = data.readUInt32BE(4); bitDepth = data[8]; colorType = data[9]; }
  else if (type === 'IDAT') idat.push(data);
  else if (type === 'IEND') break;
  off += 12 + len;
}
const channels = { 0: 1, 2: 3, 4: 2, 6: 4 }[colorType];
const raw = zlib.inflateSync(Buffer.concat(idat));
const stride = w * channels;
const out = Buffer.alloc(h * stride);
const paeth = (a, b, c) => { const p = a + b - c, pa = Math.abs(p-a), pb = Math.abs(p-b), pc = Math.abs(p-c); return pa<=pb&&pa<=pc?a:pb<=pc?b:c; };
for (let y = 0; y < h; y++) {
  const f = raw[y*(stride+1)];
  const line = raw.subarray(y*(stride+1)+1, y*(stride+1)+1+stride);
  for (let x = 0; x < stride; x++) {
    const a = x>=channels?out[y*stride+x-channels]:0;
    const b = y>0?out[(y-1)*stride+x]:0;
    const c = y>0&&x>=channels?out[(y-1)*stride+x-channels]:0;
    let v = line[x];
    if (f===1) v+=a; else if (f===2) v+=b; else if (f===3) v+=(a+b)>>1; else if (f===4) v+=paeth(a,b,c);
    out[y*stride+x] = v & 0xff;
  }
}
const lum = (x, y) => { const i = y*stride + x*channels; return 0.2126*out[i] + 0.7152*out[i+1] + 0.0722*out[i+2]; };

const xml = fs.readFileSync(xmlFile, 'utf8');
const re = new RegExp(`resource-id="[^"]*${idSuffix}"[^>]*bounds="\\[(\\d+),(\\d+)\\]\\[(\\d+),(\\d+)\\]"`);
const m = xml.match(re);
if (!m) { console.log(`  [${idSuffix}] tidak ditemukan di dump`); process.exit(0); }
const [x1, y1, x2, y2] = m.slice(1).map(Number);
let min = 255, max = 0, dark = 0, total = 0;
for (let y = y1; y < y2; y++) for (let x = x1; x < x2; x++) {
  const l = lum(x, y); total++;
  if (l < min) min = l;
  if (l > max) max = l;
  if (l < 110) dark++;
}
const bg = max;
const contrast = (Math.max(bg, min) + 0.05) / (Math.min(bg, min) + 0.05);
console.log(`  [${idSuffix}] ${x2-x1}x${y2-y1}px  lum min=${min.toFixed(0)} max=${max.toFixed(0)}  pixel gelap=${(dark/total*100).toFixed(1)}%  rasio kontras≈${contrast.toFixed(1)}:1 ${contrast >= 3 ? 'OK' : 'RENDAH'}`);
