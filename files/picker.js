(() => {
  const filter = document.getElementById('ll-filter');
  const search = document.getElementById('ll-search');
  const searchButton = filter.querySelector('button');
  const results = document.getElementById('ll-results');
  const status = document.getElementById('ll-status');
  const login = document.getElementById('login-form');
  const actions = () => [...results.querySelectorAll('.ll-action')];
  let pending;
  let pageRequest;
  let delay;
  let submitted = false;
  let displayedQuery = search.defaultValue;

  document.querySelector('.ll-shortcuts').hidden = false;

  function load(url, wait = 0, paging = false) {
    clearTimeout(delay);
    pending?.abort();
    const query = search.value;
    const request = new AbortController();
    pending = request;

    // Keep the cursor through failed retries. An edit or reset starts a new search.
    pageRequest = paging ? {url, query} : null;

    // Retire old actions immediately, including during the typing delay.
    results.inert = true;
    results.setAttribute('aria-busy', 'true');
    results.querySelectorAll('button').forEach(button => button.disabled = true);
    status.textContent = 'Searching…';
    delay = setTimeout(async () => {
      const timeout = setTimeout(() => request.abort(), 10000);
      try {
        const response = await fetch(url, {
          headers: {'X-LL-Results': '1'},
          signal: request.signal,
          cache: 'no-store',
          redirect: 'error'
        });
        if (!response.ok) throw new Error();
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const page = doc.getElementById('ll-page');
        if (!page) throw new Error();
        if (pending !== request) return;

        results.replaceChildren(page);
        displayedQuery = query;
        pageRequest = null;
        const count = actions().length;
        status.textContent = count ? count + (count === 1 ? ' account shown' : ' accounts shown')
          : page.textContent.trim();
      } catch {
        if (pending !== request) return;
        results.textContent = 'Could not load accounts. Press Search to try again.';
        status.textContent = results.textContent;
      } finally {
        clearTimeout(timeout);
        if (pending === request) {
          pending = null;
          results.inert = false;
          results.removeAttribute('aria-busy');
          if (paging && (document.activeElement === document.body || document.activeElement === searchButton)) {
            (results.querySelector('#ll-page') || searchButton).focus();
          }
        }
      }
    }, wait);
  }

  function find(wait) {
    const url = new URL(filter.action);
    url.searchParams.set('q', search.value);
    load(url, wait);
  }

  search.addEventListener('input', () => find(220));
  filter.addEventListener('submit', event => {
    event.preventDefault();
    if (pageRequest?.query === search.value) {
      load(pageRequest.url, 0, true);
      return;
    }
    search.focus();
    find(0);
  });

  results.addEventListener('click', event => {
    const link = event.target.closest('a');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const clear = link.classList.contains('ll-clear');
    if (clear) {
      search.value = '';
      search.focus();
    }
    load(link.href, 0, !clear);
  });

  document.querySelector('.ll-picker').addEventListener('keydown', event => {
    if (event.isComposing || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      search.focus();
      search.value = '';
      find(0);
      return;
    }
    if (pending || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
    const buttons = actions();
    const position = buttons.indexOf(event.target);
    if (!buttons.length || (position < 0 && event.target !== search && event.target.id !== 'll-page')) return;
    event.preventDefault();
    if (event.key === 'ArrowDown') {
      buttons[Math.min(position + 1, buttons.length - 1)].focus();
    } else if (position === 0) {
      search.focus();
    } else {
      buttons[position < 0 ? buttons.length - 1 : position - 1].focus();
    }
  });

  login.addEventListener('submit', event => {
    if (pending || submitted || search.value !== displayedQuery || !event.submitter?.matches('.ll-action')) {
      event.preventDefault();
      return;
    }
    submitted = true;
  });
  window.addEventListener('pageshow', () => {
    submitted = false;
    if (search.value !== displayedQuery) find(0);
  });
})();
