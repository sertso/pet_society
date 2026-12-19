// Small HTML overlay for naming a bonded cat (Phaser has no text input of its own).
// The server filters the name; this only collects it.
export function askName(current: string, title = 'Name your cat', maxLength = 16): Promise<string | null> {
  if (document.querySelector('.name-dialog')) return Promise.resolve(null); // one at a time
  return new Promise((resolve) => {
    const wrap = document.createElement('div');
    wrap.className = 'name-dialog';
    const form = document.createElement('form');
    const titleEl = document.createElement('p');
    titleEl.textContent = title;
    const input = document.createElement('input');
    input.maxLength = maxLength;
    input.value = current;
    input.autocomplete = 'off';
    const row = document.createElement('div');
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.textContent = 'Cancel';
    const ok = document.createElement('button');
    ok.type = 'submit';
    ok.textContent = 'Save';
    row.append(cancel, ok);
    form.append(titleEl, input, row);
    wrap.append(form);
    document.body.append(wrap);
    input.focus();
    const done = (value: string | null) => {
      wrap.remove();
      resolve(value);
    };
    cancel.addEventListener('click', () => done(null));
    wrap.addEventListener('click', (e) => e.target === wrap && done(null));
    input.addEventListener('keydown', (e) => e.key === 'Escape' && done(null));
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      done(input.value.trim() || null);
    });
  });
}
