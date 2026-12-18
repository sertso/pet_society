// Blocks edits to real .env files (allows .env.example). Reads the hook JSON from stdin.
let raw = '';
process.stdin.on('data', (c) => (raw += c));
process.stdin.on('end', () => {
  try {
    const input = JSON.parse(raw || '{}');
    const p = String(input?.tool_input?.file_path || '').replace(/\\/g, '/');
    const base = p.split('/').pop() || '';
    if (/^\.env(\..+)?$/.test(base) && !base.endsWith('.example')) {
      console.error(`Blocked: do not edit ${base}. Use .env.example and environment secrets.`);
      process.exit(2);
    }
  } catch {}
  process.exit(0);
});
