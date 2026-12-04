// VendasView: deixa o app instalável no celular. Não guarda dados de vendas: tudo vem sempre do servidor.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => {
  if (e.request.mode !== 'navigate') return;
  e.respondWith(fetch(e.request).catch(() => new Response(
    '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>VendasView</title>' +
    '<body style="font:17px sans-serif;background:#fdfaf2;color:#2a2418;padding:40px 20px;text-align:center">' +
    '<h1 style="font-size:22px">Sem internet agora</h1><p>O VendasView precisa de internet para mostrar suas vendas. Assim que a conexão voltar, é só abrir de novo.</p>',
    {headers: {'Content-Type': 'text/html; charset=utf-8'}})));
});
