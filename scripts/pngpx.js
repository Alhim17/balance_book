// Baca pixel PNG tanpa library eksternal: node pngpx.js <file> <x> <y>
const fs = require('fs');
const zlib = require('zlib');

const file = process.argv[2];
const px = parseInt(process.argv[3], 10);
const py = parseInt(process.argv[4], 10);
const buf = fs.readFileSync(file);

if (buf.readUInt32BE(0) !== 0x89504e47) throw new Error('bukan PNG');

let off = 8;
let w = 0, h = 0, bitDepth = 0, colorType = 0;
const idat = [];
while (off < buf.length) {
  const len = buf.readUInt32BE(off);
  const type = buf.toString('ascii', off + 4, off + 8);
  const data = buf.subarray(off + 8, off + 8 + len);
  if (type === 'IHDR') {
    w = data.readUInt32BE(0);
    h = data.readUInt32BE(4);
    bitDepth = data[8];
    colorType = data[9];
  } else if (type === 'IDAT') {
    idat.push(data);
  } else if (type === 'IEND') break;
  off += 12 + len;
}
if (bitDepth !== 8) throw new Error('bitDepth ' + bitDepth + ' tidak didukung');
const channels = { 0: 1, 2: 3, 3: 1, 4: 2, 6: 4 }[colorType];
if (!channels) throw new Error('colorType ' + colorType + ' tidak didukung');

const raw = zlib.inflateSync(Buffer.concat(idat));
const stride = w * channels;
const out = Buffer.alloc(h * stride);
const paeth = (a, b, c) => {
  const p = a + b - c, pa = Math.abs(p - a), pb = Math.abs(p - b), pc = Math.abs(p - c);
  return pa <= pb && pa <= pc ? a : pb <= pc ? b : c;
};

for (let y = 0; y < h; y++) {
  const filter = raw[y * (stride + 1)];
  const line = raw.subarray(y * (stride + 1) + 1, y * (stride + 1) + 1 + stride);
  for (let x = 0; x < stride; x++) {
    const a = x >= channels ? out[y * stride + x - channels] : 0;
    const b = y > 0 ? out[(y - 1) * stride + x] : 0;
    const c = y > 0 && x >= channels ? out[(y - 1) * stride + x - channels] : 0;
    let v = line[x];
    if (filter === 1) v += a;
    else if (filter === 2) v += b;
    else if (filter === 3) v += (a + b) >> 1;
    else if (filter === 4) v += paeth(a, b, c);
    out[y * stride + x] = v & 0xff;
  }
}

const at = (x, y) => {
  const i = y * stride + x * channels;
  return [out[i], out[i + 1] ?? out[i], out[i + 2] ?? out[i]];
};
const [r, g, b] = at(px, py);
const lum = 0.2126 * r + 0.7152 * g + 0.0722 * b;
console.log(`${file} (${px},${py}) rgb=(${r},${g},${b}) #${[r, g, b].map((v) => v.toString(16).padStart(2, '0')).join('')} luminance=${lum.toFixed(1)} -> ${lum > 140 ? 'TERANG' : 'GELAP'}  [size ${w}x${h}]`);
