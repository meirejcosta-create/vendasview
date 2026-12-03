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
.gate .passos{list-style:none;padding:0;margin:4px 0 8px;counter-reset:p}
.gate .passos li{counter-increment:p;margin:0 0 16px;font-size:15.5px}
.gate .passos li>p{margin:0 0 8px;color:var(--ink)}
.gate .passos li>p::before{content:counter(p);display:inline-flex;width:26px;height:26px;border-radius:50%;background:var(--gold);color:#fff;font-weight:800;font-size:14px;align-items:center;justify-content:center;margin-right:8px}
.gate .passos svg text{stroke:none;paint-order:normal;font-family:system-ui,sans-serif}
.gate .passos svg{display:block;width:100%;height:auto;border-radius:12px;border:1px solid var(--line);background:#fff}
.abrir{display:block;text-align:center;font-weight:800;padding:11px;border-radius:12px;border:1.5px solid var(--gold);color:var(--goldtx)!important;text-decoration:none;margin:6px 0 2px}
.gate textarea{font:inherit;font-size:15px;width:100%;min-height:86px;padding:12px 14px;border-radius:12px;border:1.5px solid var(--line);background:var(--bg);color:var(--ink);resize:vertical}
.gate textarea:focus-visible{outline:3px solid var(--gold);outline-offset:1px}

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
.gate .link+.link{margin-left:18px}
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
.gate .tabs{display:flex;gap:8px;margin:4px 0 14px}
.gate .tabs button{flex:1;font:inherit;font-size:15.5px;font-weight:800;padding:10px;border-radius:12px;border:1.5px solid var(--line);background:var(--bg);color:var(--ink);cursor:pointer;min-height:46px}
.gate .tabs button[aria-pressed="true"]{border-color:var(--gold);background:var(--tint);color:var(--goldtx)}
.gate .ligada{font-size:14px;color:var(--soft);margin:0 0 10px}
.pend{background:var(--tint);border:1px solid var(--line);border-radius:14px;padding:12px 16px;margin:14px 0 0;font-size:15px}
.pend summary{cursor:pointer;font-weight:700;list-style-position:outside}
.pend ul{list-style:none;padding:0;margin:10px 0 4px}
.pend li{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;padding:6px 0;border-top:1px solid var(--line)}
.pend .selo{font-size:12.5px;font-weight:800;padding:2px 9px;border-radius:999px;background:var(--panel);border:1px solid var(--gold);color:var(--goldtx)}
.pend p{margin:6px 0 0;color:var(--soft);font-size:14px}
.gate .quem{list-style:none;padding:0;margin:6px 0 4px}
.gate .quem label{display:flex;gap:10px;align-items:center;margin:0 0 8px;padding:12px 14px;border:1.5px solid var(--line);border-radius:12px;background:var(--bg);font-weight:600;font-size:15.5px;cursor:pointer}
.gate .quem input{width:auto;margin:0;accent-color:var(--gold)}
.gate .quem label:has(input:checked){border-color:var(--gold);background:var(--tint)}
.lnk{all:unset;cursor:pointer;color:var(--goldtx);font-weight:700;text-decoration:underline}
.alert{background:color-mix(in srgb,var(--hot) 12%,var(--panel));border:1px solid var(--hot);border-radius:14px;padding:12px 16px;margin:18px 0 0;font-weight:600}
'''
src=re.sub(r'</style>(\s*<svg width="0")',lambda m:css+'</style>'+m.group(1),src,count=1)
# 4. botões na faixa e aviso
src=src.replace('<div class="acct" id="acct">Produtor Hotmart</div>','<div><div class="acct" id="acct">Seu painel</div><div class="acts"><button id="btnPlat" type="button">Ligar outra plataforma</button><button id="btnAtualizar" type="button">Atualizar agora</button><button id="btnSair" type="button">Sair</button></div></div>',1)
src=src.replace('<main','<div class="wrap" id="aviso" hidden><div class="alert" id="avisoTx"></div></div>\n<div class="wrap" id="pend" hidden><details class="pend" id="pendTx"></details></div>\n<main',1)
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
    <h1 id="hConectar">Ligar sua plataforma de vendas</h1>
    <p id="pLe">O VendasView só <b>lê</b> suas vendas. Não muda nada na sua conta e não mexe no seu dinheiro.</p>
    <p class="ligada" id="pLigadas" hidden></p>
    <div class="tabs" role="group" aria-label="Plataforma"><button type="button" data-plat="hotmart" aria-pressed="true">Hotmart</button><button type="button" data-plat="kiwify" aria-pressed="false">Kiwify</button><button type="button" data-plat="eduzz" aria-pressed="false">Eduzz</button></div>
    <div id="gHotmart">
    __HOTMART__
    </div>
    <div id="gKiwify" hidden>
    <ol>
      <li>Entre no <a href="https://dashboard.kiwify.com.br" target="_blank" rel="noopener">painel da Kiwify</a> e abra <b>Apps</b>, depois <b>API</b>.</li>
      <li>Clique em <b>Criar API Key</b> e dê o nome VendasView.</li>
      <li>Copie o Client ID, o Client Secret e o Account ID (fica no mesmo lugar) e cole aqui embaixo.</li>
    </ol>
    <label for="iKid">Client ID</label><input id="iKid" autocomplete="off" spellcheck="false">
    <label for="iKsec">Client Secret</label><input id="iKsec" autocomplete="off" spellcheck="false">
    <label for="iKacc">Account ID</label><input id="iKacc" autocomplete="off" spellcheck="false">
    </div>
    <div id="gEduzz" hidden>
    <p>Na Eduzz não precisa copiar código nenhum. Clique no botão, entre com o seu login da Eduzz e autorize o VendasView a <b>ler</b> suas vendas.</p>
    <a class="go" id="aEduzz" href="eduzz.php" style="display:block;text-align:center;text-decoration:none;box-sizing:border-box">Conectar Eduzz</a>
    <p class="hint" id="hEduzz">Depois de autorizar, a Eduzz traz você de volta para cá.</p>
    </div>
    <p class="hint" id="hCodigos">Os códigos ficam guardados criptografados e nunca aparecem de novo na tela.</p>
    <button class="go" type="submit" id="bLigar">Ligar Hotmart</button>
    <p class="err" id="eConectar" role="alert"></p>
    <button class="link" type="button" id="bPainel" hidden>Voltar ao painel</button>
    <button class="link" type="button" id="bSair2">Sair</button>
  </form>
  <form id="fQuem" hidden>
    <h1>Qual destes nomes é você?</h1>
    <p>Nas suas vendas aparecem você e seus sócios, como produtor ou coprodutor. Toque no seu nome para o VendasView saber qual parte de cada venda é sua.</p>
    <p class="hint" id="pTroca" hidden>Ao trocar, o VendasView refaz as contas de todas as vendas já gravadas com o novo nome. Os valores de "quanto ficou com você" vão mudar.</p>
    <div class="quem" id="lQuem" role="radiogroup" aria-label="Seu nome nas vendas"></div>
    <button class="go" type="submit" id="bQuem">Sim, sou eu</button>
    <p class="err" id="eQuem" role="alert"></p>
    <button class="link" type="button" id="bNaoAchei">Não me achei na lista</button>
    <button class="link" type="button" id="bQuemCancela" hidden>Cancelar</button>
    <p class="hint" id="pNaoAchei" hidden>Seu nome não está aqui? Escreva para <a href="mailto:contato@vendasview.com">contato@vendasview.com</a> e conte qual nome você usa na Hotmart. A gente acerta com você.</p>
  </form>
  <div id="fEspera" hidden>
    <h1>Buscando suas vendas</h1>
    <p>Na primeira vez o VendasView busca os últimos 13 meses de vendas. Isso pode levar alguns minutos. Pode deixar esta página aberta ou voltar depois.</p>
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
const tela=id=>{$('gate').hidden=!id;['fEmail','fCodigo','fConectar','fQuem','fEspera'].forEach(x=>$(x).hidden=x!==id);if(id){const f=$(id).querySelector('input');if(f)setTimeout(()=>f.focus(),50)}};
const ocupado=(f,on)=>{const b=f.querySelector('.go');if(b)b.disabled=on};
let emailAtual='',espera=null;
const NOME={hotmart:'Hotmart',kiwify:'Kiwify',eduzz:'Eduzz'};
let conexoes=[],plat='hotmart',eduzzOk=false;
const escolher=k=>{plat=k;document.querySelectorAll('[data-plat]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.plat===k));$('gHotmart').hidden=k!=='hotmart';$('gKiwify').hidden=k!=='kiwify';$('gEduzz').hidden=k!=='eduzz';$('bLigar').hidden=k==='eduzz';$('hCodigos').hidden=$('pLe').hidden=k==='eduzz'||k==='hotmart';$('bLigar').textContent=k==='hotmart'?'Conectar minha Hotmart':'Ligar '+NOME[k];
  if(k==='eduzz'){$('aEduzz').style.display=eduzzOk?'block':'none';$('hEduzz').textContent=eduzzOk?'Depois de autorizar, a Eduzz traz você de volta para cá.':'A conexão com a Eduzz está quase pronta. Em breve este botão aparece aqui.'}$('eConectar').textContent='';
  const ja=conexoes.find(c=>c.plataforma===k);$('hConectar').textContent=ja?`Trocar a chave da ${NOME[k]}`:(k==='hotmart'?'Conecte sua Hotmart em 3 passos':'Ligar sua plataforma de vendas')};
const abrirConectar=()=>{const ligadas=conexoes.map(c=>NOME[c.plataforma]||c.plataforma);
  $('pLigadas').hidden=!ligadas.length;$('pLigadas').textContent=ligadas.length?(ligadas.length>1?'Já ligadas: ':'Já ligada: ')+ligadas.join(', ')+'.':'';
  $('bPainel').hidden=!conexoes.length;const tem=k=>conexoes.some(c=>c.plataforma===k);escolher(tem('hotmart')&&!tem('kiwify')?'kiwify':'hotmart');tela('fConectar')};
let quemTroca=false;
const nv=n=>n.toLocaleString('pt-BR')+(n===1?' venda':' vendas');
const abrirQuem=(q,troca)=>{quemTroca=troca;$('lQuem').innerHTML=q.opcoes.map((o,i)=>`<label><input type="radio" name="quem" value="${esc(o.id)}"${(troca?o.nome===q.atual:i===0)?' checked':''}> <span>${esc(o.nome)} · ${nv(o.vendas)}</span></label>`).join('');
  $('pTroca').hidden=!troca;$('bQuemCancela').hidden=!troca;$('bQuem').textContent=troca?'Trocar e refazer as contas':'Sim, sou eu';$('pNaoAchei').hidden=true;$('eQuem').textContent='';tela('fQuem')};
const VER={hotmart:'Hotmart',kiwify:'Kiwify',eduzz:'Eduzz'};
const pendentes=()=>{const ps=(D.pendentes||[]);$('pend').hidden=!ps.length;if(!ps.length)return;
  const moedas=[...new Set(ps.map(x=>x.m))],n=ps.length,tot=moedas.length===1?money(ps.reduce((a,x)=>a+x.b,0),moedas[0])+' em ':'';
  const cab=n===1?`${tot}1 venda ainda sem a divisão da plataforma. Entra nos totais assim que a divisão chegar.`:`${tot}${n.toLocaleString('pt-BR')} vendas ainda sem a divisão da plataforma. Entram nos totais assim que a divisão chegar.`;
  const pl=k=>VER[k]||'plataforma';
  $('pendTx').innerHTML=`<summary>${esc(cab)}</summary><ul>${ps.map(x=>`<li><span>${fdate(x.d)}</span><span>${esc(D.nomes[x.p]||'')}</span><b>${money(x.b,x.m)}</b><span class="selo">${x.dias>7?'Esperando há '+x.dias+' dias':'Aguardando '+esc(pl(x.pl))}</span></li>`).join('')}</ul>`
   +`<p>${esc(ps.some(x=>x.pl==='hotmart')?'A Hotmart':'A '+pl(ps[0].pl))} já avisou desta venda, mas ainda não mandou como o dinheiro foi dividido (ou a cotação, se a venda foi em outra moeda). Até isso chegar, ela fica fora dos totais, e o VendasView confere de novo a cada hora.</p>`
   +(ps.some(x=>x.dias>7)?`<p>Esta venda está esperando a Hotmart há mais de 7 dias. Escreva para <a href="mailto:contato@vendasview.com">contato@vendasview.com</a> que a gente olha com você.</p>`:'')};
async function iniciar(){
  let eu;try{eu=await api('eu')}catch(e){if(e.status===401){tela('fEmail');return}$('heroH').textContent=e.message;return}
  conexoes=eu.conexoes;eduzzOk=!!eu.eduzz;
  const qs=new URLSearchParams(location.search);if(qs.has('erro')||qs.has('ligada')){history.replaceState(null,'',location.pathname);if(qs.get('ligada'))toast(NOME[qs.get('ligada')]+' ligada. Buscando as vendas…')}
  if(qs.has('erro')){abrirConectar();escolher('eduzz');$('eConectar').textContent=qs.get('erro');return}
  if(!conexoes.length){abrirConectar();return}
  if(!conexoes.some(c=>c.ultima_sync)){tela('fEspera');const er=conexoes.find(c=>c.erro);$('eEspera').textContent=er?er.erro:'';clearTimeout(espera);espera=setTimeout(iniciar,20000);return}
  if(eu.quem&&!eu.quem.confirmado){abrirQuem(eu.quem,false);return}
  tela(null);
  const avisos=conexoes.filter(c=>c.erro).map(c=>`A última atualização da ${NOME[c.plataforma]} deu erro: ${c.erro}${c.status==='erro'?' Se você trocou a chave na '+NOME[c.plataforma]+', ligue de novo em "Ligar outra plataforma".':''}`);
  const novas=conexoes.filter(c=>!c.ultima_sync&&!c.erro).map(c=>`Buscando suas vendas da ${NOME[c.plataforma]}. Na primeira vez pode levar alguns minutos; elas aparecem aqui sozinhas.`);
  $('aviso').hidden=!(avisos.length||novas.length);$('avisoTx').textContent=[...avisos,...novas].join(' ');
  if(novas.length){clearTimeout(espera);espera=setTimeout(iniciar,30000)}
  const j=await api('dados');D=j;
  const ns=conexoes.map(c=>NOME[c.plataforma]),nomes=ns.length>1?ns.slice(0,-1).join(', ')+' e '+ns[ns.length-1]:ns[0];
  $('acct').textContent=`${nomes} de ${D.meta.conta} · ${fdate(D.meta.inicio)} a ${fdate(D.meta.fim)} · atualizado ${D.meta.atualizado}`;
  const wh=conexoes.map(c=>c.plataforma==='hotmart'?`<p>Aviso de venda nova da Hotmart (opcional): cadastre este endereço em Hotmart, Ferramentas, Webhook: <code style="word-break:break-all">${esc(c.webhook)}</code></p>`:c.plataforma==='kiwify'?`<p>Aviso de venda nova da Kiwify (opcional): cadastre este endereço em Kiwify, Apps, Webhooks: <code style="word-break:break-all">${esc(c.webhook)}</code></p>`:`<p>Aviso de venda nova da Eduzz (recomendado, traz os nomes dos coprodutores): cadastre este endereço no Console da Eduzz, em Webhooks, com o evento de comissão processada: <code style="word-break:break-all">${esc(c.webhook)}</code></p>`).join('');
  const pla=D.meta.plano?`<p>Seu plano: <b>${esc(D.meta.plano)}</b>, com ${esc(D.meta.historico)} de vendas.${D.meta.upgrade&&!NA_LOJA?` Quer ver mais tempo para trás? <a href="${esc(D.meta.upgrade)}" target="_blank" rel="noopener">Conheça os planos com mais histórico</a>.`:''}</p>`:'';
  const cmp=eu.compras?`<p>Venda do VendasView: ${eu.compras.fundadores} de 100 vagas de Fundador vendidas. Endereço de aviso de compras para cadastrar na Hotmart (Ferramentas, Webhook, produto VendasView). Não compartilhe: <code style="word-break:break-all">${esc(eu.compras.url)}</code></p>`:'';
  const qm=eu.quem&&eu.quem.atual?`<p>Você nas vendas: <b>${esc(eu.quem.atual)}</b> · <button class="lnk" type="button" id="bTrocaQuem">Trocar</button></p>`:'';
  $('foot').innerHTML=`<p>Os números vêm direto da ${esc(nomes)}, só para leitura. O VendasView atualiza sozinho a cada hora e na hora em que chega aviso de venda nova.</p>${qm}${pla}${wh}${cmp}`;
  if(qm)$('bTrocaQuem').onclick=()=>abrirQuem(eu.quem,true);
  pendentes();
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
$('bNaoAchei').onclick=()=>{$('pNaoAchei').hidden=false};
$('bQuemCancela').onclick=()=>tela(null);
$('fQuem').onsubmit=async e=>{e.preventDefault();const f=e.target;const r=f.querySelector('input[name=quem]:checked');if(!r)return;ocupado(f,true);$('eQuem').textContent='';
  try{const j=await api('quem',{id:r.value});toast(j.refazendo&&quemTroca?'Pedido feito. Em até 10 minutos os números novos aparecem.':'Anotado! Agora o painel mostra quanto ficou com você.');await iniciar()}
  catch(er){$('eQuem').textContent=er.message}finally{ocupado(f,false)}};
$('fConectar').onsubmit=async e=>{e.preventDefault();const f=e.target;ocupado(f,true);$('eConectar').textContent='';
  const dados=plat==='kiwify'?{plataforma:'kiwify',client_id:$('iKid').value,client_secret:$('iKsec').value,account_id:$('iKacc').value}:{plataforma:'hotmart',basic:$('iBasic').value};
  try{await api('conectar',dados);['iBasic','iKid','iKsec','iKacc'].forEach(x=>$(x).value='');toast(NOME[plat]+' ligada. Buscando as vendas…');await iniciar()}
  catch(er){$('eConectar').textContent=er.message}finally{ocupado(f,false)}};
document.querySelectorAll('[data-plat]').forEach(b=>b.onclick=()=>escolher(b.dataset.plat));
$('btnPlat').onclick=abrirConectar;$('bPainel').onclick=()=>tela(null);
const sairJa=async()=>{try{await api('sair',{})}catch(e){}location.reload()};
$('btnSair').onclick=sairJa;$('bSair2').onclick=sairJa;
$('btnAtualizar').onclick=async()=>{try{await api('atualizar',{});toast('Pedido feito. Em até 10 minutos os números novos aparecem.')}catch(e){toast(e.message)}};
iniciar().catch(e=>{$('heroH').textContent='Não consegui carregar os dados.'});'''
src=src[:a]+loader+src[b:]
troca=[
 ("['h','Hotmart (taxas)','--hot']","['h','Taxas da plataforma','--hot']"),
 ("let D=null,st={p:'all',co:'',per:'12m',cur:'BRL',shown:100}","let D=null,st={p:'all',co:'',per:'12m',cur:'BRL',pl:'all',shown:100}"),
 ("return D.vendas.filter(x=>x.d>=s&&x.m===st.cur&&","return D.vendas.filter(x=>x.d>=s&&x.m===st.cur&&(st.pl==='all'||x.pl===st.pl)&&"),
 ("const pname=id=>","const PLN={hotmart:'Hotmart',kiwify:'Kiwify',eduzz:'Eduzz'};const plats=()=>[...new Set(D.vendas.map(x=>x.pl))];\nconst PL=()=>st.pl!=='all'?PLN[st.pl]:(plats().length===1?PLN[plats()[0]]:'Plataformas');\nconst pname=id=>"),
 ("  $('fPer').innerHTML=","  const pls=plats();$('fPlat').innerHTML=pls.length>1?[['all','Todas as plataformas'],...pls.map(k=>[k,PLN[k]||k])].map(([k,l])=>`<button class=\"chip\" data-pl=\"${esc(k)}\" aria-pressed=\"${st.pl===k}\">${esc(l)}</button>`).join(''):'';\n  $('fPer').innerHTML="),
 ('<div class="chips" id="fPer"','<div class="chips" id="fPlat" role="group" aria-label="Plataforma"></div>\n  <div class="chips" id="fPer"'),
 ("dividido entre você, Hotmart, coprodutores e afiliados.","dividido entre você, taxas da plataforma, coprodutores e afiliados."),
 ("box('Hotmart ficou com',","box((PL()==='Plataformas'?'Plataformas ficaram':PL()+' ficou')+' com',"),
 ("{k:'h',l:'Hotmart',n:1,f:M},{k:'c',l:'Coprodutores'","{k:'h',l:'Taxas',n:1,f:M},{k:'c',l:'Coprodutores'"),
 ("{k:'dt',l:'Data',f:fdate},{k:'t',l:'Transação'}","{k:'dt',l:'Data',f:fdate},{k:'pl',l:'Plataforma',f:v=>esc(PLN[v]||v)},{k:'t',l:'Transação'}"),
 ("{k:'h',l:'Hotmart',n:1,f:M},{k:'c',l:'Coprod.'","{k:'h',l:'Taxas',n:1,f:M},{k:'c',l:'Coprod.'"),
 ("já sem a taxa Hotmart, que foi","já sem a taxa da plataforma, que foi"),
 ("não é um produto da Hotmart.","não é um produto da Hotmart, da Kiwify nem da Eduzz."),
 ("  const cur=e.target.closest('[data-cur]');","  const pl=e.target.closest('[data-pl]');if(pl){st.pl=pl.dataset.pl;st.shown=100;controls();render();return}\n  const cur=e.target.closest('[data-cur]');"),
 ("${fdate(since())} a ${fdate(D.meta.fim)} · ${arr.length","${st.pl!=='all'?' na '+esc(PL())+' ·':''} ${fdate(since())} a ${fdate(D.meta.fim)} · ${arr.length"),
]
for a,b in troca:
    assert a in src,a
    src=src.replace(a,b,1)


# ---- Tela de ligar a Hotmart: textos do copy-base seção 22 (Offer & Lead Gen Strategist + Content Creator) e ilustrações ----
TXT={
 'p1':'Abra a página de Credenciais da Hotmart e clique em <b>Criar credencial</b>.',
 'abrir':'Abrir Credenciais da Hotmart',
 'p2':'Marque <b>API Hotmart</b> e clique em <b>Criar credencial</b> de novo.',
 'p3':'Copie o código <b>Basic</b> antes de fechar a janela, porque a Hotmart mostra ele uma vez só. Cole no campo abaixo. Só ele basta.',
 'rotulo':'Código Basic da Hotmart',
 'placeholder':'Cole aqui o código Basic',
 'seguranca':'O VendasView só lê suas vendas. Não muda nada na sua conta.',
 'dica':'Fechou a janela antes de copiar? Tudo bem: apague essa credencial na Hotmart e crie outra.',
 'ajuda':'Travou em algum passo? Escreva para <a href="mailto:contato@vendasview.com">contato@vendasview.com</a> que a gente te ajuda.',
}
G='#a8802a'
def tela(conteudo):
    return ('<svg viewBox="0 0 320 170" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" font-family="system-ui,sans-serif">'
            '<rect x="0" y="0" width="320" height="22" fill="#f3efe6"/><circle cx="12" cy="11" r="3.5" fill="#d8cdb4"/><circle cx="24" cy="11" r="3.5" fill="#d8cdb4"/><circle cx="36" cy="11" r="3.5" fill="#d8cdb4"/>'
            '<rect x="50" y="5" width="200" height="12" rx="6" fill="#fff"/><text x="58" y="14" style="font-size:8px;font-weight:500;fill:#8a8170">app.hotmart.com/tools/credentials</text>'
            + conteudo + '</svg>')
IL1=tela('<text x="16" y="52" style="font-size:17px;font-weight:700;fill:#2a2418">Credenciais Hotmart</text>'
  '<rect x="16" y="64" width="150" height="7" rx="3" fill="#e9e3d6"/><rect x="16" y="77" width="120" height="7" rx="3" fill="#e9e3d6"/>'
  f'<rect x="196" y="36" width="110" height="26" rx="6" fill="#2a2418"/><text x="251" y="53" style="font-size:10px;font-weight:700;fill:#fff" text-anchor="middle">+ Criar credencial</text>'
  f'<rect x="191" y="31" width="120" height="36" rx="9" fill="none" stroke="{G}" stroke-width="3"/>'
  '<rect x="16" y="104" width="180" height="40" rx="6" fill="#fbf1d5"/><rect x="24" y="114" width="150" height="6" rx="3" fill="#ecdcae"/><rect x="24" y="126" width="120" height="6" rx="3" fill="#ecdcae"/>')
IL2=tela('<rect x="0" y="22" width="320" height="148" fill="#2a2418" opacity=".25"/>'
  '<rect x="45" y="36" width="230" height="124" rx="10" fill="#fff"/><text x="60" y="58" style="font-size:11px;font-weight:700;fill:#2a2418">Criar credencial</text>'
  '<text x="60" y="76" style="font-size:7.8px;font-weight:500;fill:#5a5243">Para qual integração você quer criar uma credencial?</text>'
  f'<circle cx="66" cy="93" r="5" fill="none" stroke="{G}" stroke-width="2"/><circle cx="66" cy="93" r="2.5" fill="{G}"/><text x="77" y="96" style="font-size:9.5px;font-weight:700;fill:#2a2418">API Hotmart</text>'
  f'<rect x="56" y="83" width="88" height="20" rx="6" fill="none" stroke="{G}" stroke-width="2.5"/>'
  '<circle cx="66" cy="112" r="5" fill="none" stroke="#c9c0ad" stroke-width="1.5"/><text x="77" y="115" style="font-size:9.5px;font-weight:500;fill:#8a8170">Zapier</text>'
  '<rect x="128" y="130" width="50" height="20" rx="5" fill="#f3efe6"/><text x="153" y="143" style="font-size:8.5px;font-weight:500;fill:#5a5243" text-anchor="middle">Cancelar</text>'
  f'<rect x="184" y="130" width="80" height="20" rx="5" fill="#2a2418"/><text x="224" y="143" style="font-size:8.5px;font-weight:700;fill:#fff" text-anchor="middle">Criar credencial</text>'
  f'<rect x="180" y="126" width="88" height="28" rx="8" fill="none" stroke="{G}" stroke-width="2.5"/>')
def campo(y,nome,larg,dest=False):
    c=f'<text x="30" y="{y}" style="font-size:8.5px;font-weight:700;fill:{"#2a2418" if dest else "#8a8170"}">{nome}</text>'
    c+=f'<rect x="30" y="{y+5}" width="{larg}" height="16" rx="4" fill="#f6f3ec"/><rect x="36" y="{y+11}" width="{larg-40}" height="4" rx="2" fill="#d8cdb4"/>'
    c+=f'<rect x="{30+larg+6}" y="{y+5}" width="16" height="16" rx="4" fill="{G if dest else "#e9e3d6"}"/><rect x="{30+larg+10}" y="{y+9}" width="7" height="8" rx="1.5" fill="none" stroke="#fff" stroke-width="1.3"/>'
    if dest: c+=f'<rect x="24" y="{y-11}" width="{larg+34}" height="38" rx="8" fill="none" stroke="{G}" stroke-width="2.5"/>'
    return c
IL3=tela('<rect x="16" y="30" width="288" height="132" rx="10" fill="#fff" stroke="#e9e3d6"/>'
  + campo(48,'Client ID',200) + campo(84,'Client Secret',200) + campo(122,'Basic',230,True))
HOT=(f'<ol class="passos"><li><p>{TXT["p1"]}</p><a class="abrir" href="https://app.hotmart.com/tools/credentials" target="_blank" rel="noopener">{TXT["abrir"]} ↗</a>{IL1}</li>'
     f'<li><p>{TXT["p2"]}</p>{IL2}</li><li><p>{TXT["p3"]}</p>{IL3}</li></ol>'
     f'<label for="iBasic">{TXT["rotulo"]}</label><textarea id="iBasic" autocomplete="off" spellcheck="false" autocapitalize="off" placeholder="{TXT["placeholder"]}"></textarea>'
     f'<p class="hint">{TXT["seguranca"]}</p><p class="hint">{TXT["dica"]}</p><p class="hint">{TXT["ajuda"]}</p>')
src=src.replace('__HOTMART__',HOT,1)

# Períodos longos para os planos Plus e Premium, e o mesmo mês em outros anos
troca2=[
 ("const PER=[['mes','Este mês'],['30d','30 dias'],['3m','3 meses'],['6m','6 meses'],['12m','12 meses']];",
  "const PER0=[['mes','Este mês'],['30d','30 dias'],['3m','3 meses'],['6m','6 meses'],['12m','12 meses']],PERL=[['24m','2 anos',731],['36m','3 anos',1096],['tudo','Tudo',0]];let PER=PER0.slice();\nconst DIAS={'30d':30,'3m':91,'6m':182,'12m':366,'24m':731,'36m':1096};\nfunction montaPer(){const ini=D.vendas.reduce((m,x)=>x.d<m?x.d:m,D.meta.fim);const span=(new Date(D.meta.fim)-new Date(ini))/864e5;PER=PER0.slice();if(span>370){PERL.forEach(([k,l,n])=>{if(k==='tudo'||span>n-366+30)PER.push([k,l])})}if(!PER.some(p=>p[0]===st.per))st.per='12m'}"),
 ("  const n={'30d':30,'3m':91,'6m':182,'12m':366}[st.per];d.setDate(d.getDate()-n+1);return d.toISOString().slice(0,10)}",
  "  if(st.per==='tudo')return D.vendas.reduce((m,x)=>x.d<m?x.d:m,D.meta.fim);\n  const n=DIAS[st.per];d.setDate(d.getDate()-n+1);return d.toISOString().slice(0,10)}"),
 ("  $('fPer').innerHTML=PER.map(","  montaPer();$('fPer').innerHTML=PER.map("),
 ("${per==='este mês'?'neste mês':'nos últimos '+per}","${per==='este mês'?'neste mês':per==='tudo'?'em todo o histórico':'nos últimos '+per}"),
 ("if(cw>=34||(keys.length-1-i)%2===0)g+=","if((keys.length-1-i)%stp===0)g+="),
 ('      <div class="fig" id="fig"></div>','      <div class="fig" id="fig"></div>\n      <p class="note" id="anos" hidden></p>'),
 ("  hero(t);kpis(t);chart(arr);","  hero(t);kpis(t);chart(arr);anos();"),
 ("if(o.b&&(cw>=58||o.b===mx))g+=","if(o.b&&(cw>=58||(o.b===mx&&!(lab++))))g+="),
 ("let g='';const y=v=>T+","let g='',lab=0;const stp=cw>=34?1:Math.ceil(50/cw);const y=v=>T+"),
 ("${MES[+k.slice(5)-1]}${k.slice(5)==='01'||i===0?' '+k.slice(2,4):''}","${MES[+k.slice(5)-1]}${stp>1||k.slice(5)==='01'||i===0?' '+k.slice(2,4):''}"),
 ("function chart(arr){",
  "function anos(){const el=$('anos');const mm=D.meta.fim.slice(5,7);const all=D.vendas.filter(x=>x.m===st.cur&&(st.pl==='all'||x.pl===st.pl)&&(st.p==='all'||x.p==st.p)&&(!st.co||x.cp.some(z=>z[0]===st.co)));const y={};all.forEach(x=>{if(x.d.slice(5,7)===mm){const k=x.d.slice(0,4);y[k]=(y[k]||0)+x.v}});const ks=Object.keys(y).sort().reverse();\n  if(ks.length<2||!PER.some(p=>p[0]==='24m')){el.hidden=true;return}el.hidden=false;const NM=['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'][+mm-1];el.innerHTML='<b>Mês de '+NM+' em cada ano</b>, o que ficou com você: '+ks.map(k=>esc(k)+(k===D.meta.fim.slice(0,4)?' (até agora)':'')+' '+esc(mbig(y[k],st.cur))).join(' · ')}\nfunction chart(arr){"),
]
for a,b in troca2:
    assert a in src,a
    src=src.replace(a,b,1)
src=src.replace('<meta name="robots" content="noindex">','<meta name="robots" content="noindex">\n<link rel="icon" href="/favicon.svg" type="image/svg+xml">\n<link rel="manifest" href="manifest.webmanifest">\n<link rel="apple-touch-icon" href="icone-180.png">\n<meta name="theme-color" content="#a8802a">\n<meta name="apple-mobile-web-app-title" content="VendasView">\n<meta name="mobile-web-app-capable" content="yes">\n<meta name="apple-mobile-web-app-capable" content="yes">',1)
src=src.replace("iniciar().catch(e=>","if('serviceWorker' in navigator)navigator.serviceWorker.register('sw.js').catch(()=>{});\niniciar().catch(e=>",1)
# No app do Google Play (TWA) não mostramos links de compra (regra de pagamentos da loja)
src=src.replace('<script>',"<script>\nconst NA_LOJA=(()=>{const r=document.referrer.startsWith('android-app://');try{if(r||location.search.includes('loja=play'))sessionStorage.setItem('vv_loja','1');return sessionStorage.getItem('vv_loja')==='1'}catch(e){return r}})();",1)
src=src.replace('<title>VendasView</title>','<title>VendasView · Painel</title>',1)
open(RAIZ+'/public_html/app/index.html','w',encoding='utf-8').write(src)
print(len(src))
