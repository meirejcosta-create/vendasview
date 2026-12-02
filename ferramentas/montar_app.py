# Gera public_html/app/index.html a partir do painel de demonstração (mesmo visual dourado).
# Uso: python3 ferramentas/montar_app.py
import re,sys
import os
RAIZ=os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
src=open(RAIZ+'/public_html/demo/index.html',encoding='utf-8').read()
# 1. tira faixa de demonstração
src=re.sub(r'<div style="background:#2e7d55;color:#fff;text-align:center[^\n]*</div>\n','',src,count=1)
# 2. tira gerador de dados fictícios
a=src.index('<script>function gerarDemo()'); b=src.index('</script>',a)+len('</script>\n')
src=src[:a]+src[b:]
# 3. CSS das telas de entrada
css=r'''
.gate{position:fixed;inset:0;z-index:20;background:var(--bg);overflow:auto;display:flex;align-items:flex-start;justify-content:center;padding:max(6vh,24px) 16px 40px}
.gate .box{width:100%;max-width:460px;background:var(--panel);border:1px solid color-mix(in srgb,var(--gold) 45%,transparent);border-radius:22px;padding:26px 24px 22px}
.gate .brand{margin-bottom:18px}
.gate h1{font-size:24px;line-height:1.25;margin:0 0 6px;font-weight:700}
.gate p{margin:0 0 14px;color:var(--soft);font-size:15.5px}
.gate label{display:block;font-size:14px;font-weight:700;margin:12px 0 6px}
.gate input{font:inherit;font-size:17px;width:100%;padding:12px 14px;border-radius:12px;border:1.5px solid var(--line);background:var(--bg);color:var(--ink)}
.gate input:focus-visible{outline:3px solid var(--gold);outline-offset:1px}
.gate .code{letter-spacing:.35em;font-weight:700;text-align:center;font-size:24px}
.gate .go{font:inherit;font-size:17px;font-weight:800;width:100%;margin-top:18px;padding:13px;border-radius:14px;border:0;background:var(--gold);color:#fff;cursor:pointer;min-height:50px}
.gate .go[disabled]{opacity:.6;cursor:wait}
.gate .link{all:unset;cursor:pointer;color:var(--goldtx);font-weight:700;font-size:14.5px;margin-top:14px;display:inline-block}
.gate .err{color:var(--hot);font-weight:700;font-size:14.5px;margin:12px 0 0;min-height:1em}
.gate ol{padding-left:20px;margin:0 0 6px;font-size:15px}
.gate ol li{margin:4px 0}
.gate a{color:var(--goldtx);font-weight:700}
.gate .hint{font-size:13.5px;color:var(--soft);margin:6px 0 0}
.gate .wait{display:flex;gap:12px;align-items:center;background:var(--tint);border-radius:14px;padding:14px;margin-top:8px;font-weight:600}
.spin{width:22px;height:22px;border-radius:50%;border:3px solid var(--line);border-top-color:var(--gold);animation:sp 1s linear infinite;flex:none}
@keyframes sp{to{transform:rotate(360deg)}}
.acts{display:flex;gap:8px;justify-content:flex-end;margin-top:6px;flex-wrap:wrap}
.acts button{font:inherit;font-size:13.5px;font-weight:700;padding:6px 12px;border-radius:999px;border:1.5px solid color-mix(in srgb,var(--sunink) 35%,transparent);background:transparent;color:var(--sunink);cursor:pointer;min-height:36px}
.acts button:hover{background:color-mix(in srgb,var(--panel) 50%,transparent)}
.alert{background:color-mix(in srgb,var(--hot) 12%,var(--panel));border:1px solid var(--hot);border-radius:14px;padding:12px 16px;margin:18px 0 0;font-weight:600}
'''
src=re.sub(r'</style>(\s*<svg width="0")',lambda m:css+'</style>'+m.group(1),src,count=1)
# 4. botões na faixa e aviso
src=src.replace('<div class="acct" id="acct">Produtor Hotmart</div>','<div><div class="acct" id="acct">Produtor Hotmart</div><div class="acts"><button id="btnAtualizar" type="button">Atualizar agora</button><button id="btnSair" type="button">Sair</button></div></div>',1)
src=src.replace('<main','<div class="wrap" id="aviso" hidden><div class="alert" id="avisoTx"></div></div>\n<main',1)
# 5. telas de entrada
gate=r'''<div class="gate" id="gate" hidden><div class="box">
  <div class="brand"><svg aria-hidden="true"><use href="#logo"/></svg><div><div class="word">Vendas<span>View</span></div><div class="tag">Veja quanto cada venda deixa no seu bolso</div></div></div>
  <form id="fEmail" hidden>
    <h1>Entrar no VendasView</h1>
    <p>Digite seu e-mail. Vamos mandar um código de 6 números para você entrar, sem senha.</p>
    <label for="iEmail">Seu e-mail</label>
    <input id="iEmail" type="email" autocomplete="email" inputmode="email" required>
    <button class="go" type="submit">Receber código</button>
    <p class="err" id="eEmail" role="alert"></p>
  </form>
  <form id="fCodigo" hidden>
    <h1>Confira seu e-mail</h1>
    <p id="pCodigo">Mandamos um código de 6 números. Ele vale por 10 minutos. Se não chegar, olhe a caixa de spam.</p>
    <label for="iCodigo">Código</label>
    <input id="iCodigo" class="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
    <button class="go" type="submit">Entrar</button>
    <p class="err" id="eCodigo" role="alert"></p>
    <button class="link" type="button" id="bVoltar">Usar outro e-mail ou pedir novo código</button>
  </form>
  <form id="fConectar" hidden>
    <h1>Ligar sua Hotmart</h1>
    <p>O VendasView só <b>lê</b> suas vendas. Ele não muda nada na sua conta. Você faz isso uma vez só.</p>
    <ol>
      <li>Abra a <a href="https://app.hotmart.com/tools/credentials" target="_blank" rel="noopener">página de Credenciais da Hotmart</a> (Ferramentas, Credenciais Hotmart).</li>
      <li>Clique em <b>Criar credencial</b>, escolha <b>API Hotmart</b> e dê o nome VendasView.</li>
      <li>Copie os três códigos que aparecem e cole aqui embaixo.</li>
    </ol>
    <label for="iCid">Client ID</label><input id="iCid" autocomplete="off" spellcheck="false" required>
    <label for="iCsec">Client Secret</label><input id="iCsec" autocomplete="off" spellcheck="false" required>
    <label for="iBasic">Basic</label><input id="iBasic" autocomplete="off" spellcheck="false" required>
    <p class="hint">Os códigos ficam guardados criptografados e nunca aparecem de novo na tela.</p>
    <button class="go" type="submit">Ligar Hotmart</button>
    <p class="err" id="eConectar" role="alert"></p>
    <button class="link" type="button" id="bSair2">Sair</button>
  </form>
  <div id="fEspera" hidden>
    <h1>Buscando suas vendas</h1>
    <p>Na primeira vez o VendasView busca os últimos 13 meses na Hotmart. Isso pode levar alguns minutos. Pode deixar esta página aberta ou voltar depois.</p>
    <div class="wait"><span class="spin" aria-hidden="true"></span><span id="tEspera">Conectado. Começando a busca…</span></div>
    <p class="err" id="eEspera" role="alert"></p>
  </div>
</div></div>
'''
src=src.replace('<div class="toast" id="toast" role="status"></div>','<div class="toast" id="toast" role="status"></div>\n'+gate,1)
# 6. carregamento real
a=src.index('Promise.resolve(gerarDemo())'); b=src.index('\n}\n</script>',a)
loader=r'''const api=async(acao,dados)=>{const r=await fetch('api.php?acao='+acao,dados===undefined?{credentials:'same-origin',cache:'no-store'}:{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-VV':'1'},body:JSON.stringify(dados)});
  let j={};try{j=await r.json()}catch(e){}if(!r.ok){const er=new Error(j.erro||'Não deu certo. Tente de novo.');er.status=r.status;throw er}return j};
const tela=id=>{$('gate').hidden=!id;['fEmail','fCodigo','fConectar','fEspera'].forEach(x=>$(x).hidden=x!==id);if(id){const f=$(id).querySelector('input');if(f)setTimeout(()=>f.focus(),50)}};
const ocupado=(f,on)=>{const b=f.querySelector('.go');if(b)b.disabled=on};
let emailAtual='',espera=null;
async function iniciar(){
  let eu;try{eu=await api('eu')}catch(e){if(e.status===401){tela('fEmail');return}$('heroH').textContent=e.message;return}
  const hm=eu.conexoes.find(c=>c.plataforma==='hotmart');
  if(!hm){tela('fConectar');return}
  if(hm.sincronizando&&!hm.ultima_sync){tela('fEspera');if(hm.erro)$('eEspera').textContent=hm.erro;clearTimeout(espera);espera=setTimeout(iniciar,20000);return}
  tela(null);
  $('aviso').hidden=!hm.erro;$('avisoTx').textContent=hm.erro?'A última atualização da Hotmart deu erro: '+hm.erro+(hm.status==='erro'?' Se você trocou as credenciais na Hotmart, ligue de novo.':''):'';
  const j=await api('dados');D=j;
  $('acct').textContent=`Hotmart de ${D.meta.conta} · ${fdate(D.meta.inicio)} a ${fdate(D.meta.fim)} · atualizado ${D.meta.atualizado}`;
  $('foot').innerHTML=`<p>Os números vêm direto da sua Hotmart, só para leitura. O VendasView atualiza sozinho a cada hora e na hora em que a Hotmart avisa uma venda nova.</p><p>Aviso de venda nova (opcional): cadastre este endereço em Hotmart, Ferramentas, Webhook: <code style="word-break:break-all">${esc(hm.webhook)}</code></p>`;
  if(!D.vendas.length){$('heroH').textContent='Ainda não encontramos vendas aprovadas';$('heroP').textContent='Se você vendeu nos últimos 13 meses, espere a próxima atualização.';return}
  if(!D.vendas.some(x=>x.m===st.cur))st.cur=D.vendas[0].m;
  controls();render();
}
$('fEmail').onsubmit=async e=>{e.preventDefault();const f=e.target;ocupado(f,true);$('eEmail').textContent='';
  try{emailAtual=$('iEmail').value.trim();await api('codigo',{email:emailAtual});$('pCodigo').textContent=`Se ${emailAtual} tiver acesso, chega em instantes um código de 6 números. Ele vale por 10 minutos. Se não chegar, olhe a caixa de spam.`;$('iCodigo').value='';tela('fCodigo')}
  catch(er){$('eEmail').textContent=er.message}finally{ocupado(f,false)}};
$('fCodigo').onsubmit=async e=>{e.preventDefault();const f=e.target;ocupado(f,true);$('eCodigo').textContent='';
  try{await api('entrar',{email:emailAtual,codigo:$('iCodigo').value});await iniciar()}catch(er){$('eCodigo').textContent=er.message}finally{ocupado(f,false)}};
$('bVoltar').onclick=()=>tela('fEmail');
$('fConectar').onsubmit=async e=>{e.preventDefault();const f=e.target;ocupado(f,true);$('eConectar').textContent='';
  try{await api('conectar',{client_id:$('iCid').value,client_secret:$('iCsec').value,basic:$('iBasic').value});['iCid','iCsec','iBasic'].forEach(x=>$(x).value='');await iniciar()}
  catch(er){$('eConectar').textContent=er.message}finally{ocupado(f,false)}};
const sairJa=async()=>{try{await api('sair',{})}catch(e){}location.reload()};
$('btnSair').onclick=sairJa;$('bSair2').onclick=sairJa;
$('btnAtualizar').onclick=async()=>{try{await api('atualizar',{});toast('Pedido feito. Em até 10 minutos os números novos aparecem.')}catch(e){toast(e.message)}};
iniciar().catch(e=>{$('heroH').textContent='Não consegui carregar os dados.'});'''
src=src[:a]+loader+src[b:]
src=src.replace('<meta name="robots" content="noindex">','<meta name="robots" content="noindex">\n<link rel="icon" href="/favicon.svg" type="image/svg+xml">',1)
src=src.replace('<title>VendasView</title>','<title>VendasView · Painel</title>',1)
open(RAIZ+'/public_html/app/index.html','w',encoding='utf-8').write(src)
print(len(src))
