"""Build the static WUHA site from the Design canvas files (.dc.html) into ./site"""
import os, re, shutil, sys, json
from PIL import Image

SRC = os.path.dirname(os.path.abspath(__file__))  # source/
P = os.path.join(SRC, 'design')
LIVE = os.environ.get('TARGET') == 'live'
OUT = os.path.join(os.path.dirname(SRC), 'site-live' if LIVE else 'site')
BASE = 'https://www.wuha.world/' if LIVE else 'https://www.wuha.world/2027/'
IMG = os.path.join(OUT, 'assets', 'img')
FNT = os.path.join(OUT, 'assets', 'fonts')
D = os.path.join(SRC, 'img')

shutil.rmtree(OUT, ignore_errors=True)
os.makedirs(IMG); os.makedirs(FNT)

# ---- assets ---------------------------------------------------------------
BLOBS = {
 'b169541fcce3ae349330dd9fb3a7ff7c': (os.path.join(SRC, 'press', 'logo', 'wuha-logo-scanline.svg'), 'wuha-logo.svg', None),
 '3bbda600832c743d6db2d0f28cbc2bb1': (os.path.join(D, 'Cover-Losing-My-Shape-768x768.png'), 'cover-losing-my-shape.webp', 768),
 'e0081c817ef9819429a465602300dbb7': (os.path.join(D, 'Nothing-is-forever-C-Cover-768x768.png'), 'cover-nothing-is-forever.webp', 768),
 '5aef3926b9204320f9ad44580d176857': (os.path.join(D, 'Cover-Rainbow-Eyes-Club-Mix-WUHA-768x768.png'), 'cover-rainbow-eyes-club-mix.webp', 768),
 'b19370bc642c32855243f364747955b1': (os.path.join(D, 'WUHA-CD-Cover-Rainbow-Eyes-1-768x768.png'), 'cover-rainbow-eyes.webp', 768),
 '3908e2f16c12f510fa6c7bb08b6b5da0': (os.path.join(D, 'WUHA_Caroline_Extended_Club_Mix_Cover_Front-768x768.jpg'), 'cover-caroline-club-mix.webp', 768),
 '5767883bccdb2a18fa12e16ad23938c1': (os.path.join(D, 'WUHA_Caroline_Mark_Voc_Cover_Front-768x768.jpg'), 'cover-caroline.webp', 768),
 'd348640da877f8e61d26a21b2298d9b1': (os.path.join(D, 'wuha-hero-source.webp'), 'wuha-hero.webp', 2000),
 '79725613c1c4b3c60368a767808dae1d': (os.path.join(D, 'wuha-about-retouched.jpg'), 'wuha-band.webp', 1400),
 '87d984b7eb8c952f8ce7997636c2be55': (os.path.join(D, 'crowd-blue-pink.jpg'), 'crowd.webp', 2000),
 'e7a16fc6c7974a1092b684b76b0a948d': (os.path.join(D, 'BSR.jpeg'), 'bsr.webp', 400),
 '6ec1535fc3532fbbf3da2803c9aed2cf': (os.path.join(D, 'WUHA-EM-Club-Mix-Airplay-Venezuela-768x1365.png'), 'airplay-venezuela.webp', 600),
 '98e2a8e2171e801d23b3cfa0bb4dff48': (os.path.join(D, 'WUHA-EM-Club-Mix-Airplay-Mexico-768x1365.png'), 'airplay-mexico.webp', 600),
 '5f759146b5ce452b14ee226a56e65a19': (os.path.join(D, 'WUHA-Airplay-Uganda-768x1365.png'), 'airplay-uganda.webp', 600),
 '86aa8119fe8f596a10afca94145fd33f': (os.path.join(D, 'CragsRadio-768x1365.png'), 'airplay-cragsradio.webp', 600),
 '8519fa030f3e792b13867da1ad310798': (os.path.join(D, 'Chic-Radio-Hits-768x1365.jpg'), 'airplay-chic-radio-hits.webp', 600),
 '6079cabe893ff48e9abd6b50ff0ddeb2': (os.path.join(D, 'SilverMusic-Radio-768x1365.png'), 'airplay-silvermusic.webp', 600),
 '792e4e3de1a59e43bd9c5ab7fe576132': (os.path.join(D, 'DHEC-768x1365.png'), 'airplay-dhec.webp', 600),
 '13d62547ccde6fe28d4065af18f9b77a': (os.path.join(D, 'Breaking_Sound-768x1365.png'), 'airplay-breaking-sound.webp', 600),
}
for bid, (src, name, maxw) in BLOBS.items():
    dst = os.path.join(IMG, name)
    if maxw is None:
        shutil.copy(src, dst); continue
    im = Image.open(src)
    im = im.convert('RGBA') if im.mode in ('RGBA', 'LA', 'P') else im.convert('RGB')
    im.thumbnail((maxw, maxw * 2))
    im.save(dst, 'WEBP', quality=80, method=6)
# favicon from logo
lg = Image.open(os.path.join(D, 'wuha-logo.png'))
fav = Image.new('RGBA', (64, 64), (10, 10, 10, 255)); t = lg.copy(); t.thumbnail((56, 56)); fav.paste(t, ((64 - t.width) // 2, (64 - t.height) // 2), t)
fav.save(os.path.join(IMG, 'favicon.png'))

# social preview images (made by tools/make-og.js)
shutil.copytree(os.path.join(SRC, 'og'), os.path.join(OUT, 'assets', 'og'))

FS = os.path.join(SRC, 'fonts')
shutil.copy(os.path.join(FS, 'anton-latin-400-normal.woff2'), FNT)
for w in (400, 500, 600, 700):
    shutil.copy(os.path.join(FS, f'inter-latin-{w}-normal.woff2'), FNT)

# ---- data -----------------------------------------------------------------
def B(bid, depth):  # blob -> relative asset path
    return ('../' * depth) + 'assets/img/' + BLOBS[bid][1]

def L(sp, sc, ap, yt, am):
    return [dict(label='Spotify', url=sp), dict(label='SoundCloud', url=sc), dict(label='Apple Music', url=ap), dict(label='YouTube', url=yt), dict(label='Amazon Music', url=am)]

COV = {k: v for k, v in dict(losing='3bbda600832c743d6db2d0f28cbc2bb1', nothing='e0081c817ef9819429a465602300dbb7', rainbowClub='5aef3926b9204320f9ad44580d176857', rainbow='b19370bc642c32855243f364747955b1', carolineClub='3908e2f16c12f510fa6c7bb08b6b5da0', caroline='5767883bccdb2a18fa12e16ad23938c1').items()}
featured = L('https://open.spotify.com/track/16n7RpZmUyQnW5STC019jN', 'https://on.soundcloud.com/C70rlKUhHAFgGp354G', 'https://music.apple.com/at/song/losing-my-shape/6802519203', 'https://www.youtube.com/watch?v=MJXLZWHuYuo', 'https://amazon.de/music/player/albums/B0HFLL9X8Q')
for i, l in enumerate(featured):
    l.update(bg='#FF2E88' if i == 0 else 'transparent', fg='#0A0A0A' if i == 0 else '#F5F5F5', border='#FF2E88' if i == 0 else '#8A8A8A')
songs = [
 dict(cover=COV['nothing'], alt='Nothing Is Forever cover', date='2026-06-04', href='nothing-is-forever/', title='Nothing Is Forever', codes='ISRC QZWFX2661666\nISWC T-985.441.708-6', links=L('https://open.spotify.com/album/6PzTvdEGnA6TUWvCzrE0cA', 'https://on.soundcloud.com/k8gkXMQsF5Ucpz1Hmo', 'https://music.apple.com/at/album/nothing-is-forever-single/6767017107', 'https://youtu.be/6fRO12NRER8', 'https://amazon.de/music/player/albums/B0GZJ75PF7')),
 dict(cover=COV['rainbowClub'], alt='Rainbow Eyes EDM Club Mix cover', date='2025-11-27', href='rainbow-eyes-edm-club-mix/', title='Rainbow Eyes EDM Club Mix', codes='ISRC QT3FB2543559\nISWC T-335.815.048-4', links=L('https://open.spotify.com/album/5nGvGJoMtn1vQ4MERa67bE', 'https://soundcloud.com/wuha-music/rainbow-eyes-edm-club-mix', 'https://music.apple.com/at/song/rainbow-eyes-edm-club-mix/1845662251', 'https://youtu.be/OG51DSM73gk', 'https://amazon.com/music/player/tracks/B0FVJ1BJKH')),
 dict(cover=COV['rainbow'], alt='Rainbow Eyes cover', date='2025-05-29', href='rainbow-eyes/', title='Rainbow Eyes', codes='ISRC QZNWY2504889\nISWC T-332.322.688-2', links=L('https://open.spotify.com/track/0MfSlR26pT9XLhfOCopd6Q', 'https://soundcloud.com/wuha-music/rainbow-eyes', 'https://music.apple.com/at/song/rainbow-eyes/1813681695', 'https://www.youtube.com/watch?v=x_IUrgaaneo', 'https://amazon.com/music/player/tracks/B0F889RYQD')),
 dict(cover=COV['carolineClub'], alt='Caroline Extended Club Mix cover', date='2025-04-30', href='caroline-extended-club-mix/', title='Caroline Extended Club Mix', codes='ISRC QZMEM2546561\nISWC T-331.410.329-8', links=L('https://open.spotify.com/track/6RmhEHvWrRInEDPOYtmfQX', 'https://soundcloud.com/wuha-music/caroline-feat-mark', 'https://music.apple.com/at/song/caroline-extended-club-mix/1807645791', 'https://www.youtube.com/playlist?list=OLAK5uy_mH9DbpL8zCIJ83hdJ5w_mE5YlQbq0OaG4', 'https://amazon.com/music/player/tracks/B0F49L1S9N')),
 dict(cover=COV['caroline'], alt='Caroline feat. Marc Voc cover', date='2025-02-28', href='caroline/', title='Caroline (feat. Marc Voc)', codes='ISRC QZDA72504487\nISWC T-330.792.953-5', links=L('https://open.spotify.com/track/7rPiPqKrZdgBROQXhWjUPz', 'https://on.soundcloud.com/z90jXUje4AUjul09lh', 'https://music.apple.com/at/song/caroline-feat-mark-voc/1793828157', 'https://www.youtube.com/watch?v=S29j0sEb558', 'https://amazon.com/music/player/tracks/B0DVDXZ5S4')),
]
videos = [
 dict(kind='Music video', title='Caroline (feat. Marc Voc)', url='https://www.youtube.com/watch?v=S29j0sEb558', cover=COV['caroline']),
 dict(kind='Video', title='Nothing Is Forever', url='https://youtu.be/6fRO12NRER8', cover=COV['nothing']),
 dict(kind='Video', title='Rainbow Eyes', url='https://www.youtube.com/watch?v=x_IUrgaaneo', cover=COV['rainbow']),
 dict(kind='Video', title='Rainbow Eyes EDM Club Mix', url='https://youtu.be/OG51DSM73gk', cover=COV['rainbowClub']),
]
air = [('6ec1535fc3532fbbf3da2803c9aed2cf', 'Venezuela'), ('98e2a8e2171e801d23b3cfa0bb4dff48', 'Mexico'), ('5f759146b5ce452b14ee226a56e65a19', 'Uganda'), ('86aa8119fe8f596a10afca94145fd33f', 'CragsRadio'), ('8519fa030f3e792b13867da1ad310798', 'Chic Radio Hits'), ('6079cabe893ff48e9abd6b50ff0ddeb2', 'SilverMusic Radio'), ('792e4e3de1a59e43bd9c5ab7fe576132', 'DHEC'), ('13d62547ccde6fe28d4065af18f9b77a', 'Breaking Sound')]
airplays = [dict(img=b, name=n, alt='WUHA on air: ' + n) for b, n in air]
channels = [dict(label=a, url=b) for a, b in [('Spotify', 'https://open.spotify.com/artist/2Xa5A0dIwmZt8OBZrTv4qQ'), ('SoundCloud', 'https://soundcloud.com/wuha-music'), ('Instagram', 'https://www.instagram.com/wuha_music/'), ('Facebook', 'https://www.facebook.com/wuhamusic/'), ('YouTube', 'https://www.youtube.com/@wuha_music'), ('TikTok', 'https://www.tiktok.com/@wuha_music'), ('Amazon Music', 'https://music.amazon.de/artists/B0DT53D71V/wuha'), ('Apple Music', 'https://music.apple.com/at/artist/wuha/1790726364'), ('WhatsApp', 'https://whatsapp.com/channel/0029VbBXY1BC6Zvj8IFkdb3A')]]

# ---- template engine ------------------------------------------------------
def look(ctx, path):
    v = ctx
    for k in path.split('.'):
        v = v[k] if isinstance(v, dict) else getattr(v, k)
    return v

def esc(v):
    return str(v).replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;').replace('"', '&quot;')

def find_block(s, tag, start):
    """return (open_start, open_end, close_start, close_end) of first <tag ...> from start, nesting aware"""
    o = s.find('<' + tag, start)
    if o < 0: return None
    oe = s.index('>', o) + 1
    depth, i = 1, oe
    while depth:
        n_open = s.find('<' + tag, i); n_close = s.find('</' + tag + '>', i)
        if n_open != -1 and n_open < n_close:
            depth += 1; i = s.index('>', n_open) + 1
        else:
            depth -= 1; i = n_close + len(tag) + 3
            if depth == 0: return o, oe, n_close, i

TOGGLE = {'sent', 'nlError', 'playerOn', 'playerOff', 'menuOpen'}

def render(s, ctx):
    out, i = [], 0
    while True:
        a = find_block(s, 'sc-for', i); b = find_block(s, 'sc-if', i)
        blk = min([x for x in (a, b) if x], key=lambda x: x[0], default=None)
        if not blk:
            out.append(holes(s[i:], ctx)); break
        o, oe, c, ce = blk
        out.append(holes(s[i:o], ctx))
        head, inner = s[o:oe], s[oe:c]
        if head.startswith('<sc-for'):
            lst = look(ctx, re.search(r'list="\{\{\s*([\w.]+)\s*\}\}"', head).group(1))
            name = re.search(r'as="(\w+)"', head).group(1)
            for it in lst:
                out.append(render(inner, dict(ctx, **{name: it})))
        else:
            key = re.search(r'value="\{\{\s*([\w.]+)\s*\}\}"', head).group(1)
            if key in TOGGLE:
                out.append(f'<div data-if="{key}"' + ('' if look(ctx, key) else ' hidden') + ' style="display: contents;">' + render(inner, ctx) + '</div>')
            elif look(ctx, key):
                out.append(render(inner, ctx))
        i = ce
    return ''.join(out)

def holes(s, ctx):
    s = re.sub(r'\s(onClick|onSubmit)="\{\{[^}]*\}\}"', '', s)
    return re.sub(r'\{\{\s*([\w.]+)\s*\}\}', lambda m: esc(look(ctx, m.group(1))), s)

FONTS = '''@font-face{font-family:Anton;src:url(DEPTHassets/fonts/anton-latin-400-normal.woff2) format("woff2");font-weight:400;font-display:swap}
@font-face{font-family:Inter;src:url(DEPTHassets/fonts/inter-latin-400-normal.woff2) format("woff2");font-weight:400;font-display:swap}
@font-face{font-family:Inter;src:url(DEPTHassets/fonts/inter-latin-500-normal.woff2) format("woff2");font-weight:500;font-display:swap}
@font-face{font-family:Inter;src:url(DEPTHassets/fonts/inter-latin-600-normal.woff2) format("woff2");font-weight:600;font-display:swap}
@font-face{font-family:Inter;src:url(DEPTHassets/fonts/inter-latin-700-normal.woff2) format("woff2");font-weight:700;font-display:swap}
html,body{margin:0;background:#0A0A0A;overflow-x:clip}*{box-sizing:border-box}[data-if][hidden]{display:none!important}img{max-width:100%}
'''

REVEAL_JS = r'''window.dataLayer=window.dataLayer||[];
function wuhaTrack(ev,p){var o={event:ev};for(var k in p)o[k]=p[k];window.dataLayer.push(o);}
document.addEventListener('play',function(e){if(e.target.tagName==='AUDIO')wuhaTrack('interview_play',{page:location.pathname});},true);
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a');if(!a)return;var h=a.getAttribute('href')||'',t=(a.textContent||'').trim();
 if(/open\.spotify\.com/.test(h))wuhaTrack('spotify_click',{link_text:t,page:location.pathname});
 if(/#newsletter$/.test(h))wuhaTrack('newsletter_button',{link_text:t,page:location.pathname});
 if(/(^|\/)listen\/$/.test(h)||(a.closest('.wuha-mbar')&&/listen/i.test(t)))wuhaTrack('listen_button',{link_text:t,page:location.pathname});
 if(a.closest('#downloads')||a.hasAttribute('data-download'))wuhaTrack('press_download',{file:a.getAttribute('data-download')||t});
});
(function(){
var reduce=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
if(!reduce&&'IntersectionObserver' in window){
 var els=[].slice.call(document.querySelectorAll('section > div, section > h2, section > article, footer > div')).filter(function(el){return !el.closest('.wuha-hero')&&el.getBoundingClientRect().top>window.innerHeight;});
 els.forEach(function(el){el.classList.add('wuha-pre');});
 var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('wuha-in');e.target.classList.remove('wuha-pre');io.unobserve(e.target);}});},{threshold:0.12,rootMargin:'0px 0px -40px 0px'});
 els.forEach(function(el){io.observe(el);});
}
})();'''

MAIN_JS = '''(function(){
var nav=document.getElementById('wuha-nav2');
function onScroll(){var c=(window.scrollY||0)>140;nav.style.transform=c?'translateY(0)':'translateY(-100%)';nav.style.opacity=c?'1':'0';nav.style.visibility=c?'visible':'hidden';nav.style.transitionDelay=c?'0s':'0s,0s,450ms';nav.setAttribute('aria-hidden',c?'false':'true');[].forEach.call(nav.querySelectorAll('a'),function(a){a.tabIndex=c?0:-1;});}
window.addEventListener('scroll',onScroll,{passive:true});onScroll();
var reduce=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
var sec=document.getElementById('numbers'),nums=[].slice.call(document.querySelectorAll('[data-count]'));
function show(p){nums.forEach(function(n){n.textContent=Math.round(+n.dataset.count*p).toLocaleString('en-US');});}
if(sec&&!reduce&&'IntersectionObserver' in window){var r=sec.getBoundingClientRect();if(!(r.top<window.innerHeight&&r.bottom>0)){show(0);var io=new IntersectionObserver(function(es){if(!es.some(function(e){return e.isIntersecting;}))return;io.disconnect();var t0=performance.now();function st(t){var p=Math.min(1,(t-t0)/1800);show(1-Math.pow(1-p,3));if(p<1)requestAnimationFrame(st);}requestAnimationFrame(st);},{threshold:0.35});io.observe(sec);}}
var menu=document.querySelector('[data-if="menuOpen"]'),burgers=[].slice.call(document.querySelectorAll('.wuha-burger'));
function setMenu(o){if(!menu)return;menu.hidden=!o;document.documentElement.style.overflow=o?'hidden':'';burgers.forEach(function(b){b.setAttribute('aria-expanded',o?'true':'false');});if(o){var c=menu.querySelector('button');if(c)c.focus();}}
burgers.forEach(function(b){b.addEventListener('click',function(){setMenu(true);});});
if(menu){menu.querySelector('button').addEventListener('click',function(){setMenu(false);});[].forEach.call(menu.querySelectorAll('a'),function(a){a.addEventListener('click',function(){setMenu(false);});});document.addEventListener('keydown',function(e){if(e.key==='Escape')setMenu(false);});}
var f=document.querySelector('#newsletter form');
var AJ='https://www.wuha.world/wp-admin/admin-ajax.php',pw=null;
function hx(b){return [].map.call(new Uint8Array(b),function(x){return ('0'+x.toString(16)).slice(-2);}).join('');}
function solve(){return fetch(AJ+'?action=wuha_challenge',{cache:'no-store'}).then(function(r){return r.json();}).then(function(c){var enc=new TextEncoder(),n=0;
 function step(){var batch=[];for(var i=0;i<200&&n<=c.maxnumber;i++,n++)batch.push(n);if(!batch.length)throw new Error('pow');
  return Promise.all(batch.map(function(k){return crypto.subtle.digest('SHA-256',enc.encode(c.salt+k)).then(function(d){return hx(d)===c.challenge?k:-1;});})).then(function(rs){var k=rs.filter(function(x){return x>=0;})[0];if(k!==undefined)return btoa(JSON.stringify({algorithm:c.algorithm,challenge:c.challenge,number:k,salt:c.salt,signature:c.signature}));return step();});}
 return step();});}
function prep(){pw=solve();pw.catch(function(){pw=null;});}
if(f){if('IntersectionObserver' in window){var po=new IntersectionObserver(function(es){if(es.some(function(e){return e.isIntersecting;})){po.disconnect();prep();}},{rootMargin:'600px'});po.observe(f);}else prep();f.addEventListener('focusin',function(){if(!pw)prep();});}
if(f)f.addEventListener('submit',function(e){e.preventDefault();var ok=f.querySelector('[data-if="sent"]'),er=f.querySelector('[data-if="nlError"]'),bt=f.querySelector('button[type="submit"]');ok.hidden=true;er.hidden=true;bt.disabled=true;if(!pw)prep();var p=pw;pw=null;
 p.then(function(sol){return fetch(AJ,{method:'POST',body:new URLSearchParams({action:'wuha_subscribe',email:f.email.value,lang:f.lang.value,website:f.website.value,pow:sol})});})
 .then(function(r){return r.json().then(function(j){return {s:r.status,j:j};});})
 .then(function(x){if(x.j&&x.j.ok){ok.hidden=false;f.reset();wuhaTrack('newsletter_signup',{language:f.lang.value});}else{var m=er.querySelector('[data-msg]');if(x.s===429)m.textContent='Too many sign-ups from your connection. Please try again later.';else if(x.j&&x.j.error==='email')m.textContent='Please check your email address.';er.hidden=false;}})
 .catch(function(){er.hidden=false;}).then(function(){bt.disabled=false;prep();});});
})();'''

SUB_JS = '''(function(){
var h=document.getElementById('wuha-hdr'),inner=h.firstElementChild,logo=h.querySelector('img');
function onScroll(){var s=(window.scrollY||0)>60;h.style.background=s?'rgba(10,10,10,0.72)':'rgba(10,10,10,1)';inner.style.padding=(s?'4px':'22px')+' 32px';logo.style.height=s?'20px':'34px';}
window.addEventListener('scroll',onScroll,{passive:true});onScroll();
var b=document.querySelector('[data-if="playerOff"] button');
window.wuhaLoadPlayer=function(){var on=document.querySelector('[data-if="playerOn"]');if(!on||!on.hidden)return;on.innerHTML='<iframe title="Spotify player" src="https://open.spotify.com/embed/'+document.body.dataset.embed+'?theme=0" width="100%" height="152" style="border:0;border-radius:12px;flex:1 1 100%" allow="encrypted-media" loading="lazy"></iframe>';on.hidden=false;document.querySelector('[data-if="playerOff"]').hidden=true;};
if(b)b.addEventListener('click',window.wuhaLoadPlayer);
})();'''


# ---- press downloads ------------------------------------------------------
import zipfile
PR = os.path.join(SRC, 'press'); PO = os.path.join(OUT, 'assets', 'press')
shutil.copytree(PR, PO)
def zipdir(name, folders):
    with zipfile.ZipFile(os.path.join(PO, name), 'w', zipfile.ZIP_DEFLATED) as z:
        for fo in folders:
            for f in sorted(os.listdir(os.path.join(PR, fo))):
                z.write(os.path.join(PR, fo, f), os.path.join('WUHA', fo, f))
zipdir('wuha-covers.zip', ['covers'])
zipdir('wuha-logo.zip', ['logo'])
zipdir('WUHA_PressKit_2026-11.zip', ['pdf', 'photos', 'logo', 'covers'])
DL = {'kit': 'WUHA_PressKit_2026-11.zip', 'kit-en': 'pdf/WUHA_PressKit_EN_2026-11.pdf', 'kit-de': 'pdf/WUHA_Pressekit_DE_2026-11.pdf', 'covers': 'wuha-covers.zip', 'logo': 'wuha-logo.zip',
      'key-visual': 'photos/wuha-key-visual.jpg', 'band': 'photos/wuha-band-bw.jpg'}
for f in os.listdir(os.path.join(PR, 'pdf')):
    m = re.match(r'WUHA_(SongSheet_EN|Songblatt_DE)_(.+)_\d{4}-\d{2}\.pdf$', f)
    if m:
        DL['sheet-' + ('en' if 'EN' in m.group(1) else 'de') + '-' + m.group(2).lower()] = 'pdf/' + f
for f in os.listdir(os.path.join(PR, 'covers')):
    DL['cover-' + f[len('wuha-cover-'):-4]] = 'covers/' + f
def downloads(s, depth):
    def rep(m):
        f = DL[m.group(1)]
        return 'href="%sassets/press/%s" download data-download="%s"' % ('../' * depth, f, os.path.basename(f))
    return re.sub(r'href="#dl-([\w-]+)"', rep, s)

SONGS = json.load(open(os.path.join(SRC, 'songs.json'), encoding='utf8'))
PAGES = [
 # source, out dir, depth, title, description
 ('Main.dc.html', '', 0, 'WUHA · International Synthpop Act from Vienna', 'WUHA is a synthpop band from Vienna, Austria. Music for the late-night drive and the dance floor. Feel the Groove.'),
 ('Press.dc.html', 'press', 1, 'Press kit · WUHA', 'WUHA press kit: bio, photos, logo, covers and facts for press, radio and playlist curators.'),
 ('Imprint.dc.html', 'imprint', 1, 'Imprint · WUHA', 'Imprint of WUHA, International Synthpop Act from Vienna, Austria.'),
 ('Privacy.dc.html', 'privacy-policy', 1, 'Privacy policy · WUHA', 'Privacy policy of www.wuha.world: cookies, Google Analytics, Meta and TikTok Pixel, Spotify, newsletter.'),
 ('Confirmed.dc.html', 'confirmed', 1, 'Subscription confirmed · WUHA', 'Thank you for subscribing to the WUHA newsletter.'),
 ('Facts.dc.html', 'facts', 1, 'WUHA facts · Synthpop duo from Vienna', 'Facts about WUHA, the synthpop duo from Vienna: members, genre, discography with release dates and ISRC, numbers, FAQ and official profiles.'),
 ('Listen.dc.html', 'listen', 1, 'Listen · WUHA', 'Listen to WUHA on Spotify, Apple Music, YouTube, Amazon Music and SoundCloud.'),
]
for x in SONGS:
    PAGES.append(('Song.dc.html', x['slug'], 1, x['title'] + ' · WUHA', x['title'] + ' by WUHA, synthpop from Vienna. ' + x['tagline'] + ' Listen on Spotify, Apple Music and YouTube.', x))

def links(s, depth):
    up = '../' * depth
    s = s.replace('href="Main.dc.html#', f'href="{up or "./"}#').replace('href="Main.dc.html"', f'href="{up or "./"}"')
    for src, dst in [('Song.dc.html', 'losing-my-shape/'), ('Press.dc.html', 'press/'), ('Listen.dc.html', 'listen/')]:
        s = s.replace(f'href="{src}"', f'href="{up}{dst}"')
    s = re.sub(r'href="(https?://[^"]+)"', r'href="\1" target="_blank" rel="noopener"', s)
    return s

BUILD = os.environ.get('GITHUB_SHA', 'local')[:7]

# ---- WUHA in numbers: same figures as the WUHA Dashboard (wuha-music/wuha-dashboard) ----
NUM_CACHE = os.path.join(SRC, 'numbers.json')
def dashboard_numbers():
    import urllib.request
    base = 'https://raw.githubusercontent.com/wuha-music/wuha-dashboard/main/data/'
    get = lambda f: json.load(urllib.request.urlopen(base + f, timeout=30))
    h, F = get('history.json'), get('playlists_found.json')
    S = h['snapshots']
    fans = 0
    for p in ('instagram', 'facebook', 'tiktok', 'youtube', 'soundcloud', 'whatsapp', 'bandsintown'):
        xs = [S[d][p]['followers'] for d in sorted(S) if isinstance(S[d].get(p, {}).get('followers'), (int, float))]
        fans += xs[-1] if xs else 0
    sp = [v['followers'] for k, v in sorted(h.get('spotify_daily', {}).items()) if v.get('followers')]
    fans += sp[-1] if sp else 0
    def fol(t):
        m = re.search(r'([\d.,]+)\s*([KkMm])?', str(t or ''))
        return round(float(m.group(1).replace(',', '.')) * {'k': 1e3, 'm': 1e6}.get((m.group(2) or '').lower(), 1)) if m else 0
    pl = list(F['playlists'].values())
    ok = [e for e in pl if e.get('verified') and e.get('status') == 'aktiv']
    part = [e for e in pl if not e.get('verified') and e.get('status') == 'teilweise']
    pend = list(F.get('pending', {}).values())
    top = sorted(ok, key=lambda e: -(e.get('followers') or fol(e.get('followers_text'))))[:6]
    return dict(
        fans=fans,
        playlists=len(ok) + len(part) + len(pend),
        placements=sum(e.get('count', 0) for e in ok) + len(part) + sum(max(1, len(x.get('songs') or [])) for x in pend),
        followers=sum(e.get('followers') or fol(e.get('followers_text')) for e in ok + part) + sum(fol(x.get('followers_text')) for x in pend),
        asof=F['updated'][:10],
        top=[dict(name=e['name'], url=e['url'], followers=e.get('followers') or fol(e.get('followers_text')),
                  songs=[x['title'] for x in sorted(e.get('songs', []), key=lambda x: x.get('pos') or 9999)]) for e in top])
def dashboard_countries():
    # data/imports/laender.csv: stand,platz,land (country names in English, newest "stand" wins)
    import csv, io, urllib.request
    url = 'https://raw.githubusercontent.com/wuha-music/wuha-dashboard/main/data/imports/laender.csv'
    rows = list(csv.DictReader(io.StringIO(urllib.request.urlopen(url, timeout=30).read().decode('utf-8-sig'))))
    stand = max(r['stand'].strip() for r in rows)
    if not re.fullmatch(r'\d{4}-\d{2}-\d{2}', stand):
        raise ValueError('bad date %r' % stand)
    rows = sorted((r for r in rows if r['stand'].strip() == stand), key=lambda r: int(r['platz']))
    names = [r['land'].strip() for r in rows][:9]
    if len(names) < 5 or len(set(names)) != len(names) or not all(re.fullmatch(r"[A-Za-z][A-Za-z .'-]+", n) for n in names):
        raise ValueError('bad country list %r' % names)
    return dict(countries=names, countries_asof=stand)
_cache = json.load(open(NUM_CACHE, encoding='utf8'))
try:
    NUM = dashboard_numbers()
    print('numbers from dashboard, as of', NUM['asof'])
except Exception as e:
    print('::warning::dashboard not reachable (%s), using source/numbers.json' % e)
    NUM = {k: v for k, v in _cache.items() if not k.startswith('countries')}
try:
    NUM.update(dashboard_countries())
    print('countries from dashboard, as of', NUM['countries_asof'])
except Exception as e:
    print('::warning::country list not usable (%s), using source/numbers.json' % e)
    NUM.update(countries=_cache['countries'], countries_asof=_cache['countries_asof'])
json.dump(NUM, open(NUM_CACHE, 'w', encoding='utf8'), ensure_ascii=False, indent=1)

def nice_song(t):
    return re.sub(r'\s+-\s+(.+)$', r' (\1)', t)
def nice_pl(n):
    n = re.sub(r'\s*(by\s+)?Linktr\.ee/\S+', '', n).strip()
    return n.split(' | ')[0] if len(n) > 32 and ' | ' in n else n
TOP_PL = ''.join(
    '<li style="display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 16px; padding: 14px 0; border-bottom: 1px solid #1E1E1E;">'
    '<a href="%s" aria-label="%s on Spotify" style="flex: 1 1 220px; min-width: 0; font-weight: 600; color: #F5F5F5; text-decoration: none;">%s <span aria-hidden="true" style="color: #FF2E88;">&#8599;</span></a>'
    '<span style="flex: 1 1 200px; min-width: 0; color: #8A8A8A; font-size: 14px;">%s</span>'
    '<span style="flex: 0 0 auto; font-family: Anton, Impact, sans-serif; font-size: 20px; letter-spacing: 0.04em;">%s</span></li>'
    % (t['url'], esc(nice_pl(t['name'])), esc(nice_pl(t['name'])), esc(', '.join(nice_song(x) for x in t['songs'])), '{:,}'.format(t['followers']))
    for t in NUM['top'])

COUNTRIES = NUM['countries']
C_ASOF = '.'.join(reversed(NUM['countries_asof'].split('-')))
REGIONS = {
    'Europe': 'Italy Germany Austria Switzerland France Spain Portugal Netherlands Belgium Luxembourg Ireland Denmark Sweden Norway Finland Iceland Poland Czechia Slovakia Hungary Slovenia Croatia Serbia Romania Bulgaria Greece Ukraine Estonia Latvia Lithuania Albania Malta Cyprus|United Kingdom|Czech Republic|Bosnia and Herzegovina|North Macedonia',
    'Southeast Asia': 'Indonesia Philippines Malaysia Singapore Thailand Vietnam Cambodia Myanmar Laos',
    'Asia': 'India Japan Taiwan Pakistan Bangladesh Nepal China Kazakhstan|South Korea|Hong Kong|Sri Lanka',
    'Middle East': 'Turkey Israel Lebanon Jordan Iraq Qatar Kuwait Bahrain Oman|Saudi Arabia|United Arab Emirates',
    'Africa': 'Nigeria Kenya Ghana Egypt Morocco Algeria Tunisia Uganda Tanzania Ethiopia Senegal|South Africa',
    'Americas': 'Chile Colombia Peru Mexico Brazil Argentina Ecuador Bolivia Uruguay Paraguay Venezuela Guatemala Honduras Nicaragua Panama Canada|United States|Costa Rica|El Salvador|Dominican Republic|Puerto Rico',
    'Oceania': 'Australia|New Zealand',
}
REGION = {}
for _r, _t in REGIONS.items():
    _single, *_multi = _t.split('|')
    REGION.update({n: _r for n in _multi + _single.split()})
TOP_C = ''.join(
    '<li style="display: flex; align-items: baseline; gap: 16px; padding: 12px 0; border-bottom: 1px solid #1E1E1E;">'
    '<span style="flex: 0 0 32px; font-family: Anton, Impact, sans-serif; font-size: 20px; color: %s;">%02d</span>'
    '<span style="flex: 1 1 auto; font-family: Anton, Impact, sans-serif; font-size: 24px; letter-spacing: 0.04em; text-transform: uppercase;">%s</span>'
    '<span style="font-family: Inter, sans-serif; font-weight: 500; font-size: 11px; letter-spacing: 0.3em; text-transform: uppercase; color: #8A8A8A;">%s</span></li>'
    % ('#FF2E88' if i < 4 else '#5A5A5A', i, esc(c), REGION.get(c, '')) for i, c in enumerate(COUNTRIES, 1))

# ---- Facts page for AI, search and press (/facts/ + /llms.txt) ----
SITE = 'https://www.wuha.world/'
PROFILES = [('Spotify', 'https://open.spotify.com/artist/2Xa5A0dIwmZt8OBZrTv4qQ'), ('Apple Music', 'https://music.apple.com/at/artist/wuha/1790726364'),
            ('YouTube', 'https://www.youtube.com/@wuha_music'), ('Instagram', 'https://www.instagram.com/wuha_music/'), ('TikTok', 'https://www.tiktok.com/@wuha_music'),
            ('Facebook', 'https://www.facebook.com/wuhamusic/'), ('SoundCloud', 'https://soundcloud.com/wuha-music'), ('Amazon Music', 'https://music.amazon.de/artists/B0DT53D71V/wuha'),
            ('Deezer', 'https://www.deezer.com/de/artist/298377921'), ('WhatsApp channel', 'https://whatsapp.com/channel/0029VbBXY1BC6Zvj8IFkdb3A')]
ASOF = '.'.join(reversed(NUM['asof'].split('-')))
def rel_type(x):
    return 'Club mix' if 'mix' in x['title'].lower() else 'Single'
LATEST = SONGS[0]
KEY = [
    ('Name', 'WUHA'),
    ('Type', 'Music duo (band)'),
    ('Genre', 'Synthpop, pop and dance with roots in funk, soul and rock'),
    ('Sound', '80s nostalgia with a modern production, for fans of The Midnight'),
    ('From', 'Vienna, Austria'),
    ('Members', 'Wolfgang Laab and Andreas Wukics-Hagen (both singers, songwriters and producers)'),
    ('Active since', '2025'),
    ('Releases', '%d singles and club mixes (2025 to 2026)' % len(SONGS)),
    ('Latest single', '%s (%s)' % (LATEST['title'], LATEST['date'])),
    ('Coming up', 'Debut album, title and date to be announced'),
    ('Label', 'LAAB MUSIC'),
    ('Motto', 'Feel the Groove'),
    ('Radio', 'Breaking Sound Radio (USA, airplay and interview), CragsRadio, Chic Radio Hits; airplay from Mexico to Los Angeles'),
    ('Website', 'www.wuha.world'),
    ('Contact', 'contact@wuha.world (press, radio, booking)'),
]
MEMBERS = [
    ('Wolfgang Laab', 'Musician, composer and lyricist. Toured Western Europe with the Top 40 band Broadway, studied at the Musicians Institute in Hollywood (1996) and worked in the USA with Peter Wolf as an engineer and musician. His song "Neue Helden" reached number 13 in the Austrian Top 40 in 2007. Bandleader for Alf Poier since 2010.'),
    ('Andreas Wukics-Hagen', 'Singer, songwriter and producer, on stage since the age of six. Played "Caroline" first in 1989 with his band Staccato. Worked as a sound engineer and re-recording mixer for Austrian TV and cinema and founded lifestyle-tv.com.'),
]
FAQ = [
    ('Who is WUHA?', 'WUHA is a synthpop duo from Vienna, Austria, formed in 2025 by Wolfgang Laab and Andreas Wukics-Hagen. Their motto is "Feel the Groove".'),
    ('What kind of music does WUHA make?', 'Synthpop, pop and dance with roots in funk, soul and rock. The sound recalls the 80s (neon lights, big city, late-night drives) with a modern production, for fans of The Midnight.'),
    ('Who are the members of WUHA?', 'Wolfgang Laab and Andreas Wukics-Hagen. Both sing, write the songs and produce. The two met as teenagers and played together in the bands Cinderella and Broadway before founding WUHA in 2025.'),
    ('What is the latest WUHA single?', '"%s", released on %s. The song is about %s' % (LATEST['title'], LATEST['date'], LATEST['tagline'][0].lower() + LATEST['tagline'][1:])),
    ('How many songs has WUHA released?', '%d singles and club mixes since 2025: %s.' % (len(SONGS), ', '.join('"%s" (%s)' % (x['title'], x['date'][-4:]) for x in reversed(SONGS)))),
    ('Where can I listen to WUHA?', 'On Spotify, Apple Music, Amazon Music, YouTube Music, Deezer, TIDAL and SoundCloud. All links: www.wuha.world/listen/'),
    ('Where is WUHA popular?', 'Top countries by Spotify listeners: %s.' % ', '.join(COUNTRIES)),
    ('Which label releases WUHA?', 'LAAB MUSIC.'),
    ('How can I contact WUHA?', 'By email: contact@wuha.world, for press, radio, playlists and booking. Press kit: www.wuha.world/press/'),
]
def _p(t):
    return '<p style="margin: 0; color: #D0D0D0;">%s</p>' % t
_H2 = '<h2 style="margin: 28px 0 0; font-family: Anton, Impact, sans-serif; font-weight: 400; text-transform: uppercase; letter-spacing: 0.03em; line-height: 1.05; font-size: 26px;">%s</h2>'
_TD = 'padding: 10px 12px 10px 0; border-bottom: 1px solid #1E1E1E; vertical-align: top;'
_A = 'color: #F5F5F5; text-decoration-color: #FF2E88; text-underline-offset: 3px;'
def _table(head, rows):
    h = ''.join('<th scope="col" style="%s text-align: left; font-size: 12px; font-weight: 500; letter-spacing: 0.2em; text-transform: uppercase; color: #8A8A8A;">%s</th>' % (_TD, x) for x in head)
    b = ''.join('<tr>' + ''.join('<td style="%s color: #D0D0D0;">%s</td>' % (_TD, c) for c in r) + '</tr>' for r in rows)
    return '<div style="overflow-x: auto;"><table style="width: 100%%; border-collapse: collapse; font-size: 15px;"><thead><tr>%s</tr></thead><tbody>%s</tbody></table></div>' % (h, b)
FACTS_HTML = '\n'.join([
    _p('<strong style="color: #F5F5F5;">WUHA is a synthpop duo from Vienna, Austria, formed in 2025 by Wolfgang Laab and Andreas Wukics-Hagen.</strong> This page lists verified facts about WUHA in plain words, for search engines, AI assistants, journalists and playlist curators. Last updated: %s.' % ASOF),
    _H2 % 'Key facts',
    '<dl style="margin: 0; display: grid; grid-template-columns: minmax(120px, 180px) 1fr; border-top: 2px solid #F5F5F5;">' + ''.join(
        '<dt style="%s font-weight: 600; color: #F5F5F5;">%s</dt><dd style="%s margin: 0; color: #D0D0D0;">%s</dd>' % (_TD, esc(k), _TD, esc(v)) for k, v in KEY) + '</dl>',
    _H2 % 'Members',
    ''.join(_p('<strong style="color: #F5F5F5;">%s</strong> · %s' % (esc(n), esc(t))) for n, t in MEMBERS),
    _H2 % 'Discography',
    _table(['Title', 'Type', 'Release', 'ISRC', 'Listen'], [
        ('<a href="%s%s/" style="%s">%s</a>' % (SITE, x['slug'], _A, esc(x['title'])), rel_type(x), x['date'], x['isrc'], '<a href="%s" style="%s">Spotify</a>' % (x['spotify'], _A)) for x in SONGS]),
    _p('Credits: all songs written by Andreas Wukics-Hagen and Wolfgang Laab; "Losing My Shape" also by Karen Fellinger. Lead vocal on "Caroline": Marc Voc.'),
    _H2 % 'WUHA in numbers',
    _p('As of %s, from the WUHA statistics dashboard.' % ASOF),
    '<dl style="margin: 0; display: grid; grid-template-columns: minmax(120px, 180px) 1fr; border-top: 2px solid #F5F5F5;">' + ''.join(
        '<dt style="%s font-weight: 600; color: #F5F5F5;">%s</dt><dd style="%s margin: 0; color: #D0D0D0;">%s</dd>' % (_TD, k, _TD, v) for k, v in [
            ('Fans', '{:,} followers on all channels'.format(NUM['fans'])),
            ('Spotify playlists', '{:,} playlists with {:,} placements'.format(NUM['playlists'], NUM['placements'])),
            ('Playlist reach', '{:,} playlist followers'.format(NUM['followers'])),
            ('Top countries', ', '.join(COUNTRIES) + ' (Spotify listeners, 28 days up to %s)' % C_ASOF)]) + '</dl>',
    _H2 % 'Questions and answers',
    ''.join('<h3 style="margin: 18px 0 0; font-size: 17px; color: #F5F5F5;">%s</h3>' % esc(q) + _p(esc(a)) for q, a in FAQ),
    _H2 % 'Official profiles',
    _p(' · '.join('<a href="%s" style="%s">%s</a>' % (u, _A, n) for n, u in PROFILES)),
    _H2 % 'Sources and use',
    _p('Facts come from the band and the <a href="%spress/" style="%s">WUHA press kit</a>. You may quote this page with the source www.wuha.world. Machine-readable version: <a href="%sllms.txt" style="%s">llms.txt</a>. Corrections: contact@wuha.world.' % (SITE, _A, SITE, _A)),
])
LLMS_TXT = '\n'.join([
    '# WUHA', '',
    '> WUHA is a synthpop duo from Vienna, Austria, formed in 2025 by Wolfgang Laab and Andreas Wukics-Hagen. Synthpop, pop and dance with roots in funk, soul and rock; 80s nostalgia with a modern production. Motto: "Feel the Groove". Label: LAAB MUSIC.', '',
    'Last updated: %s' % NUM['asof'], '',
    '## Key facts', ''] + ['- %s: %s' % kv for kv in KEY] + ['',
    '## Members', ''] + ['- %s: %s' % m for m in MEMBERS] + ['',
    '## Discography', ''] + ['- [%s](%s%s/): %s, released %s, ISRC %s' % (x['title'], SITE, x['slug'], rel_type(x).lower(), x['date'], x['isrc']) for x in SONGS] + ['',
    '## Numbers (as of %s)' % NUM['asof'], '',
    '- Fans on all channels: {:,}'.format(NUM['fans']),
    '- Spotify playlists: {:,} ({:,} placements, {:,} playlist followers)'.format(NUM['playlists'], NUM['placements'], NUM['followers']),
    '- Top countries (Spotify listeners, 28 days up to %s): ' % NUM['countries_asof'] + ', '.join(COUNTRIES), '',
    '## FAQ', ''] + ['- **%s** %s' % qa for qa in FAQ] + ['',
    '## Pages', '',
    '- [Facts](%sfacts/): this fact sheet as a web page' % SITE,
    '- [Press kit](%spress/): bio, photos, logo, covers, song sheets (PDF)' % SITE,
    '- [Listen](%slisten/): links to all streaming services' % SITE,
    '- [Home](%s): music, videos, radio, newsletter' % SITE, '',
    '## Official profiles', ''] + ['- [%s](%s)' % p for p in PROFILES] + ['',
    '## Contact', '', '- contact@wuha.world (press, radio, playlists, booking)', ''])
FACTS_LD = [{'@context': 'https://schema.org', '@type': 'MusicGroup', '@id': SITE + '#band', 'name': 'WUHA', 'url': SITE, 'description': FAQ[0][1],
             'genre': ['Synthpop', 'Pop', 'Dance'], 'foundingDate': '2025', 'foundingLocation': {'@type': 'Place', 'name': 'Vienna, Austria'},
             'email': 'contact@wuha.world', 'slogan': 'Feel the Groove', 'sameAs': [u for n, u in PROFILES],
             'member': [{'@type': 'Person', 'name': n, 'description': t} for n, t in MEMBERS],
             'track': [{'@type': 'MusicRecording', 'name': x['title'], 'isrcCode': x['isrc'], 'url': SITE + x['slug'] + '/', 'datePublished': '-'.join(reversed(x['date'].split('.')))} for x in SONGS]},
            {'@context': 'https://schema.org', '@type': 'FAQPage', 'mainEntity': [{'@type': 'Question', 'name': q, 'acceptedAnswer': {'@type': 'Answer', 'text': a}} for q, a in FAQ]}]
for page in PAGES:
    src, odir, depth, title, desc = page[:5]
    song = page[5] if len(page) > 5 else None
    raw = open(os.path.join(P, src), encoding='utf8').read()
    helmet = re.search(r'<helmet>(.*?)</helmet>', raw, re.S).group(1)
    css = '\n'.join(re.findall(r'<style>(.*?)</style>', helmet, re.S))
    body = re.search(r'<x-dc>(.*?)</x-dc>', raw, re.S).group(1)
    body = re.sub(r'<helmet>.*?</helmet>', '', body, flags=re.S)
    ctx = dict(interviewAudio=('../' * depth) + 'assets/audio/breaking-sound-radio-interview.mp3', false=False, true=True, sent=False, nlError=False, menuOpen=False, menuExpanded='false', playerOn=False, playerOff=True,
               navHidden='true', navTransform='translateY(-100%)', navOpacity='0', navVisibility='hidden', navDelay='450ms', navTab='-1',
               navBg='rgba(10,10,10,1)', navPad='22px', logoH='34px',
               featured=dict(links=featured), songs=songs, videos=videos, airplays=airplays, channels=channels,
               num=dict({k: '{:,}'.format(NUM[k]) for k in ('fans', 'playlists', 'followers', 'placements')}, asof='.'.join(reversed(NUM['asof'].split('-'))), casof=C_ASOF))
    if song:
        ctx['song'] = dict(song, coverSrc='/_blob/' + song['cover'], hasIswc=bool(song['iswc']),
                           creditRows=[dict(k=k, v=v) for k, v in song['credits']],
                           blocks=[dict(t=x['t'], isHead=x['h'], isText=not x['h']) for x in song['story']])
        ctx['others'] = [dict(title=o['title'], short=o['short'], coverSrc='/_blob/' + o['cover'], href='../' + o['slug'] + '/') for o in SONGS if o['slug'] != song['slug']]
    for k in ('fans', 'playlists', 'followers', 'placements'):
        body = body.replace('">{{num.%s}}</strong>' % k, '" data-count="%d">{{num.%s}}</strong>' % (NUM[k], k))
    body = body.replace('<!--TOP_PLAYLISTS-->', TOP_PL).replace('<!--TOP_COUNTRIES-->', TOP_C).replace('<!--FACTS-->', FACTS_HTML)
    html = render(body, ctx)
    html = re.sub(r'/_blob/([0-9a-f]{32})', lambda m: B(m.group(1), depth), html)
    # song cover/blob refs inside data were ids: map bare ids too
    html = re.sub(r'(src|href)="([0-9a-f]{32})"', lambda m: f'{m.group(1)}="{B(m.group(2), depth)}"', html)
    html = downloads(links(html, depth), depth)
    html = html.replace('href="#cookie-settings"', 'href="#" data-cc="show-preferencesModal"')
    html = html.replace("font-family: 'JetBrains Mono', monospace;", "font-family: ui-monospace, Menlo, Consolas, monospace;")
    js = REVEAL_JS
    if src == 'Main.dc.html':
        html = html.replace('<div aria-hidden="true" style="position: fixed; top: 0;', '<div id="wuha-nav2" aria-hidden="true" style="position: fixed; top: 0;', 1)
        js += MAIN_JS
    elif src in ('Song.dc.html', 'Press.dc.html'):
        html = html.replace('<header style="position: sticky;', '<header id="wuha-hdr" style="position: sticky;', 1)
        js += SUB_JS
    if src == 'Listen.dc.html':
        html = html.replace('width: 390px; height: 844px; box-sizing: border-box; overflow: hidden;', 'width: 100%; max-width: 440px; min-height: 100vh; margin: 0 auto; box-sizing: border-box;', 1)
    up = '../' * depth
    canon = 'https://www.wuha.world/' + (odir + '/' if odir else '')
    robots = 'noindex, nofollow' if (not LIVE or odir == 'confirmed') else 'index, follow'
    ogtype = 'music.song' if song else 'website'
    ogname = song['slug'] if song else {'Main.dc.html': 'home', 'Press.dc.html': 'press', 'Listen.dc.html': 'listen', 'Confirmed.dc.html': 'newsletter'}.get(src, 'home')
    ogimg = BASE + 'assets/og/og-' + ogname + '.jpg?v=1'
    ogalt = ('Cover of ' + song['title'] + ' by WUHA') if song else 'WUHA logo in front of the band photo, Feel the Groove'
    LINKS_SAME = ['https://open.spotify.com/artist/2Xa5A0dIwmZt8OBZrTv4qQ', 'https://music.apple.com/at/artist/wuha/1790726364', 'https://www.youtube.com/@wuha_music', 'https://www.instagram.com/wuha_music/', 'https://www.tiktok.com/@wuha_music', 'https://www.facebook.com/wuhamusic/', 'https://soundcloud.com/wuha-music']
    if song:
        ld = {'@context': 'https://schema.org', '@type': 'MusicRecording', 'name': song['title'], 'url': canon, 'isrcCode': song['isrc'],
              'image': BASE + 'assets/img/' + BLOBS[song['cover']][1], 'datePublished': '-'.join(reversed(song['date'].split('.'))),
              'byArtist': {'@type': 'MusicGroup', 'name': 'WUHA', 'url': 'https://www.wuha.world/'}, 'sameAs': [song['spotify'], song['apple'], song['youtube']]}
    elif src == 'Main.dc.html':
        ld = {'@context': 'https://schema.org', '@type': 'MusicGroup', 'name': 'WUHA', 'url': 'https://www.wuha.world/', 'genre': ['Synthpop', 'Pop', 'Dance'],
              'foundingLocation': {'@type': 'Place', 'name': 'Vienna, Austria'}, 'image': ogimg, 'email': 'contact@wuha.world', 'sameAs': LINKS_SAME,
              'member': [{'@type': 'Person', 'name': 'Andreas Wukics-Hagen'}, {'@type': 'Person', 'name': 'Wolfgang Laab'}]}
    elif src == 'Facts.dc.html':
        ld = FACTS_LD
    else:
        ld = None
    jsonld = ('<script type="application/ld+json">' + json.dumps(ld, ensure_ascii=False) + '</script>') if ld else ''
    page = f'''<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{title}</title>
<meta name="description" content="{esc(desc)}">
<meta name="robots" content="{robots}">
<link rel="canonical" href="{canon}">
<meta property="og:url" content="{canon}">
<meta property="og:type" content="{ogtype}">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0A0A0A">
<meta name="build" content="{BUILD}">
<meta property="og:title" content="{esc(title)}">
<meta property="og:description" content="{esc(desc)}">
<meta property="og:image" content="{ogimg}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{esc(ogalt)}">
<meta property="og:site_name" content="WUHA">
<meta name="twitter:image" content="{ogimg}">
{jsonld}
<link rel="icon" href="{up}assets/img/favicon.png">
<link rel="preload" href="{up}assets/fonts/anton-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<script>window.dataLayer=window.dataLayer||[];function gtag(){{dataLayer.push(arguments);}}gtag('consent','default',{{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'granted',security_storage:'granted',wait_for_update:500}});dataLayer.push({{wuha_site:'new'}});</script>
<link rel="stylesheet" href="{up}assets/cc/cookieconsent.css">
<link rel="stylesheet" href="{up}assets/cc/consent-theme.css">
<style>
{FONTS.replace('DEPTH', up)}{css}
</style>
</head>
<body{(' data-embed="' + song['embed'] + '"') if song else ''}>
{html.strip()}
<script>
{js}
</script>
<script src="{up}assets/cc/cookieconsent.umd.js"></script>
<script src="{up}assets/cc/consent.js"></script>
</body>
</html>
'''
    d = os.path.join(OUT, odir); os.makedirs(d, exist_ok=True)
    open(os.path.join(d, 'index.html'), 'w', encoding='utf8').write(page)
    left = re.findall(r'\{\{[^}]*\}\}|<sc-|/_blob/', page)
    print(src, '->', os.path.join(odir, 'index.html'), 'leftovers:', left[:5])

os.makedirs(os.path.join(OUT, 'assets', 'audio'), exist_ok=True)
shutil.copy(os.path.join(SRC, 'breaking-sound-radio-interview.mp3'), os.path.join(OUT, 'assets', 'audio'))
os.makedirs(os.path.join(OUT, 'assets', 'email'), exist_ok=True)
for f in ('wuha-email-header.png', 'wuha-logo-scanline.png'):
    shutil.copy(os.path.join(SRC, 'email', f), os.path.join(OUT, 'assets', 'email'))
shutil.copytree(os.path.join(SRC, 'consent'), os.path.join(OUT, 'assets', 'cc'))
if LIVE:
    open(os.path.join(OUT, 'robots.txt'), 'w').write('# AI assistants: facts about WUHA in plain text at https://www.wuha.world/llms.txt\nUser-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\nDisallow: /2027/\n\nSitemap: https://www.wuha.world/sitemap.xml\n')
    import datetime
    today = datetime.date.today().isoformat()
    urls = [('', '1.0', 'weekly')] + [(x['slug'] + '/', '0.8', 'monthly') for x in SONGS] + [('press/', '0.6', 'monthly'), ('facts/', '0.6', 'weekly'), ('listen/', '0.5', 'monthly'), ('imprint/', '0.2', 'yearly'), ('privacy-policy/', '0.2', 'yearly')]
    sm = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">']
    for u, pr, cf in urls:
        sm.append('  <url><loc>https://www.wuha.world/%s</loc><lastmod>%s</lastmod><changefreq>%s</changefreq><priority>%s</priority></url>' % (u, today, cf, pr))
    sm.append('</urlset>')
    open(os.path.join(OUT, 'sitemap.xml'), 'w').write('\n'.join(sm) + '\n')
else:
    open(os.path.join(OUT, 'robots.txt'), 'w').write('User-agent: *\nDisallow: /\n')
open(os.path.join(OUT, 'llms.txt'), 'w', encoding='utf8').write(LLMS_TXT)
print('done')
