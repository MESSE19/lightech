export const maxMediaSize = 5 * 1024 * 1024;
export const maxBackupMediaSize = 15 * 1024 * 1024;

export function fileType(data) {
  if (data.subarray(0, 5).toString() === '%PDF-') return 'application/pdf';
  if (data.subarray(0, 8).equals(Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]))) return 'image/png';
  if (data.subarray(0, 3).equals(Buffer.from([255, 216, 255]))) return 'image/jpeg';
  if (data.subarray(0, 4).toString() === 'RIFF' && data.subarray(8, 12).toString() === 'WEBP') return 'image/webp';
  if (['GIF87a', 'GIF89a'].includes(data.subarray(0, 6).toString())) return 'image/gif';
  if (data.subarray(4, 8).toString() === 'ftyp') return 'video/mp4';
  if (data.subarray(0, 3).toString() === 'ID3') return 'audio/mpeg';
  return '';
}

const prefix = '/api/assets/';
function visitUrls(draft, visitor) {
  for (const key of ['thumbnail', 'cover']) draft.metadata[key] = visitor(draft.metadata[key]);
  for (const node of draft.nodes) {
    for (const block of node.blocks) {
      if (['image', 'media'].includes(block.type)) block.content.url = visitor(block.content.url);
    }
  }
}
export function assetIds(draft) {
  const ids = new Set();
  visitUrls(draft, value => {
    if (value.startsWith(prefix)) ids.add(value.slice(prefix.length));
    return value;
  });
  return ids;
}
export function replaceAssetIds(draft, ids = new Map()) {
  visitUrls(draft, value => {
    if (!value.startsWith(prefix)) return value;
    const key = ids.get(value.slice(prefix.length));
    return key ? prefix + key : '';
  });
  return draft;
}
