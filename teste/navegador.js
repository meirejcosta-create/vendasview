// Usa o Chromium do Playwright para fazer o caminho de uma pessoa de verdade.
const { chromium } = require('playwright');
const fs = require('fs');
const { execFileSync } = require('child_process');
const URL = 'http://127.0.0.1:8781/app/';
const tmp = __dirname + '/tmp';
const ok = (c, m) => { if (!c) throw new Error('FALHOU: ' + m); console.log('ok  ' + m); };
const sync = (env = {}) => execFileSync('php', [__dirname + '/../servidor/sincronizar.php'], { env: { ...process.env, ...env } }).toString();
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
  const erros = []; p.on('pageerror', e => erros.push(e.message));
  await p.goto(URL);
  await p.waitForSelector('#fEmail:not([hidden])');
  ok(true, 'pede e-mail quando não está logada');
  // e-mail sem acesso não recebe código
  await p.fill('#iEmail', 'estranho@exemplo.com'); await p.click('#fEmail .go');
  await p.waitForSelector('#fCodigo:not([hidden])');
  ok(!fs.existsSync(tmp + '/emails.jsonl'), 'e-mail sem acesso não recebe código');
  await p.click('#bVoltar');
  await p.fill('#iEmail', 'Dona@Exemplo.com'); await p.click('#fEmail .go');
  await p.waitForSelector('#fCodigo:not([hidden])');
  const mail = JSON.parse(fs.readFileSync(tmp + '/emails.jsonl', 'utf8').trim().split('\n').pop());
  const cod = mail.texto.match(/(\d{6})/)[1];
  ok(mail.para === 'dona@exemplo.com', 'código enviado para a dona');
  await p.fill('#iCodigo', '000000' === cod ? '111111' : '000000'); await p.click('#fCodigo .go');
  await p.waitForFunction(() => document.getElementById('eCodigo').textContent.includes('errado'));
  ok(true, 'código errado é recusado');
  await p.fill('#iCodigo', cod); await p.click('#fCodigo .go');
  await p.waitForSelector('#fConectar:not([hidden])');
  ok(true, 'depois de entrar pede para ligar a Hotmart');
  await p.fill('#iCid', 'cid-certo'); await p.fill('#iCsec', 'errado'); await p.fill('#iBasic', 'YmFzaWMtY2VydG8=');
  await p.click('#fConectar .go');
  await p.waitForFunction(() => document.getElementById('eConectar').textContent.length > 5);
  ok(true, 'credencial errada é recusada');
  await p.fill('#iCsec', 'sec-certo'); await p.fill('#iBasic', 'Basic YmFzaWMtY2VydG8=');
  await p.click('#fConectar .go');
  await p.waitForSelector('#fEspera:not([hidden])');
  ok(true, 'credencial certa mostra a tela de espera');
  console.log(sync().trim());
  await p.reload();
  await p.waitForFunction(() => document.getElementById('gate').hidden && /Você ficou com/.test(document.getElementById('heroH').textContent));
  const tx = (await p.textContent('#kpis')).replace(/\u00a0/g, ' ');
  console.log('KPIs:', tx.replace(/\s+/g, ' '));
  ok(/Vendas\s*3/.test(tx), '3 vendas em reais (T1, T2, T4)');
  ok(tx.includes('R$ 600,00'), 'bruto R$ 600');
  ok(tx.includes('R$ 260,00'), 'você recebeu 60+80+120 = R$ 260');
  ok(tx.includes('R$ 60,00'), 'Hotmart 10+20+30 = R$ 60');
  ok(tx.includes('R$ 220,00'), 'coprodutores 30+40+150 = R$ 220');
  const mine = await p.textContent('#tMine');
  ok(mine.includes('Curso do Outro') && mine.includes('40% das vendas') && (await p.textContent('#tCo')).includes('33,3%'), 'aparece como coprodutora (40%) e percentual da sócia = 30 de 90 sem a taxa (33,3%)');
  await p.click('[data-cur="USD"]');
  const usd = (await p.textContent('#kpis')).replace(/\u00a0/g, ' ');
  ok(usd.includes('US$ 45,00') && usd.includes('US$ 5,00'), 'venda em dólar: comissão convertida (225/5 = 45) e taxa 5');
  await p.screenshot({ path: tmp + '/painel.png', fullPage: false });
  // reembolso: T2 some da Hotmart e deve sair do painel
  fs.writeFileSync(tmp + '/sem_t2', '1');
  const db = execFileSync('php', ['-r', 'require "' + __dirname + '/../servidor/lib.php"; db()->exec("UPDATE conexoes SET precisa_sync=1"); echo "";'], { env: process.env });
  console.log(sync().trim());
  // webhook
  const eu = await p.evaluate(async () => (await (await fetch('api.php?acao=eu')).json()));
  const w = await p.evaluate(async u => (await fetch(u.replace('http://127.0.0.1:8781', ''))).status, eu.conexoes[0].webhook);
  ok(w === 200, 'webhook com o endereço certo responde 200');
  const w2 = await p.evaluate(async () => (await fetch('webhook.php?id=' + 'a'.repeat(32))).status);
  ok(w2 === 404, 'webhook com endereço errado responde 404');
  // POST sem cabeçalho X-VV é recusado
  const f = await p.evaluate(async () => (await fetch('api.php?acao=atualizar', { method: 'POST' })).status);
  ok(f === 403, 'POST sem cabeçalho de proteção é recusado');
  await p.reload();
  await p.waitForFunction(() => /Você ficou com/.test(document.getElementById('heroH').textContent));
  const tx2 = await p.textContent('#kpis');
  ok(/Vendas\s*2/.test(tx2), 'venda reembolsada (T2) saiu do painel');
  // segredo não aparece em nenhuma resposta
  const tudo = await p.evaluate(async () => (await (await fetch('api.php?acao=eu')).text()) + (await (await fetch('api.php?acao=dados')).text()));
  ok(!/sec-certo|cid-certo|YmFzaWMt/.test(tudo), 'credenciais nunca voltam para a tela');
  // celular
  await p.setViewportSize({ width: 390, height: 844 });
  await p.reload(); await p.waitForFunction(() => /Você ficou com/.test(document.getElementById('heroH').textContent));
  const sw = await p.evaluate(() => document.documentElement.scrollWidth);
  ok(sw <= 390, 'sem rolagem para o lado no celular (' + sw + ')');
  await p.screenshot({ path: tmp + '/celular.png' });
  await p.click('#btnSair');
  await p.waitForSelector('#fEmail:not([hidden])');
  ok(true, 'sair volta para a tela de e-mail');
  ok(erros.length === 0, 'sem erros de JavaScript ' + erros.join(' | '));
  await b.close();
  console.log('\nTODOS OS TESTES PASSARAM');
})().catch(e => { console.error(e.message); process.exit(1); });
