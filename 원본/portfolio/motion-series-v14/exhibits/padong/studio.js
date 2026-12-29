const motion=matchMedia('(prefers-reduced-motion: reduce)');
const reel=document.querySelector('[data-reel]');
const play=document.querySelector('[data-play]');
if(reel){
  const seek=document.querySelector('[data-seek]');
  const time=document.querySelector('[data-time]');
  const chapters=[...document.querySelectorAll('[data-reel-chapter]')];
  const caseLink=document.querySelector('[data-reel-case]');
  let previous=-1;
  function syncPosition(){
    if(!Number.isFinite(reel.duration)||reel.duration<=0) return;
    seek.disabled=false;
    seek.value=String(Math.round(reel.currentTime/reel.duration*1000));
    const seconds=Math.floor(reel.currentTime)%60;
    const label=`${Math.floor(reel.currentTime/60)}:${String(seconds).padStart(2,'0')}`;
    time.textContent=label;
    seek.setAttribute('aria-valuetext',label);
    const current=Math.min(2,Math.floor(reel.currentTime/2.4));
    if(current!==previous && chapters[current]){
      previous=current;
      chapters.forEach((button,i)=>button.setAttribute('aria-pressed',String(i===current)));
      caseLink.href='case.html?id='+chapters[current].dataset.reelChapter;
    }
  }
  const sync=()=>{
    play.innerHTML=reel.paused?'재생 <span aria-hidden="true">▶</span>':'일시정지 <span aria-hidden="true">Ⅱ</span>';
    play.setAttribute('aria-label',reel.paused?'쇼릴 재생':'쇼릴 일시정지');
  };
  play.addEventListener('click',()=>reel.paused?reel.play().catch(sync):reel.pause());
  reel.addEventListener('play',sync);
  reel.addEventListener('pause',sync);
  reel.addEventListener('loadedmetadata',syncPosition);
  reel.addEventListener('timeupdate',syncPosition);
  seek.addEventListener('input',()=>{reel.currentTime=Number(seek.value)/1000*reel.duration;});
  chapters.forEach((button,index)=>button.addEventListener('click',()=>{
    if(!Number.isFinite(reel.duration))return;
    reel.pause();
    reel.currentTime=Math.min(reel.duration-.03,index*2.4+.12);
    syncPosition();
  }));
  if(!motion.matches) reel.play().catch(sync);
  motion.addEventListener('change',()=>{if(motion.matches)reel.pause();});
}

const filters=[...document.querySelectorAll('[data-filter]')];
const work=[...document.querySelectorAll('[data-type]')];
for(const button of filters){
  button.addEventListener('click',()=>{
    for(const item of filters)item.setAttribute('aria-pressed',String(item===button));
    for(const project of work)project.hidden=button.dataset.filter!=='all'&&!project.dataset.type.split(' ').includes(button.dataset.filter);
  });
}

const projects={
  sori:{title:'소리점',meta:'2026 · 음악 플랫폼 아이덴티티',summary:'보이지 않는 소리를 선과 간격으로 번역했습니다. 음악 큐레이션 화면, 플레이리스트 커버, 공연 안내까지 하나의 파형을 사용합니다.',media:'<video src="media/reel.mp4" poster="media/reel.jpg" controls playsinline preload="metadata" aria-label="소리점 모션 쇼릴"></video>',story:['소리의 높이와 세기를 읽어 선 사이의 간격과 진폭을 달리합니다. 작은 앨범 커버에서는 선을 줄여 제목을 읽기 쉽게 했습니다.','움직이는 커버에서는 개별 선이 서로 다른 속도로 진행합니다. 큰 화면에서는 전체 패턴을 쓰고 모바일에서는 가장자리의 여백을 확보했습니다.'],next:'space'},
  space:{title:'사이의 공간',meta:'2026 · 건축 전시 그래픽과 편집',summary:'도시 건축 사이의 틈을 모은 전시입니다. 포스터의 글자 사이와 도록의 사진 사이에도 의도적으로 공간을 남겼습니다.',media:'<div class="project-cover poster-space"><img src="media/space.jpg" alt="콘크리트 건물의 흑백 사진"><span aria-hidden="true">사이의<br>공간</span></div>',story:['건물 사진의 면과 모서리를 따라 글자와 드로잉을 배치했습니다. 장을 넘길 때마다 독자의 시점이 위와 아래로 바뀝니다.','전시장 벽면과 안내 리플렛에는 동일한 행간 규칙을 사용했습니다. 벽면 제목은 멀리서도 읽히게 두 줄로 나누었습니다.'],next:'after'},
  after:{title:'인쇄 이후',meta:'2025 · 독립출판 페어 캠페인',summary:'인쇄기에서 갓 나온 종이의 사선과 잉크 번짐을 온라인 포스터로 옮겼습니다.',media:'<div class="project-cover poster-after" role="img" aria-label="노란 형광색 바탕에 비스듬하게 놓인 인쇄 이후 영문 타이포그래피"><span>AFTER<br>PRINT<span>.</span></span></div>',story:['형광지와 검정 잉크 두 색을 기준으로 전단, 안내판, SNS 카드에 같은 인상을 남겼습니다.','온라인 예고 영상에서는 글자가 마치 활자판을 통과하듯 한 줄씩 어긋나며 정렬됩니다.'],next:'sori'}
};
const detail=document.querySelector('[data-case]');
if(detail){
  const id=new URLSearchParams(location.search).get('id');
  if(Object.hasOwn(projects,id)){
    const project=projects[id];
    detail.dataset.project=id;
    document.title=`${project.title} · 파동 디자인`;
    detail.querySelector('[data-case-meta]').textContent=project.meta;
    detail.querySelector('[data-case-title]').textContent=project.title;
    detail.querySelector('[data-case-summary]').textContent=project.summary;
    const gallery=detail.querySelector('[data-case-media]');
    gallery.innerHTML=project.media;
    if(id==='sori'){
      const cover=document.createElement('img');
      cover.src='media/reel.jpg';
      cover.alt='소리점의 붉은 파형 포스터';
      cover.className='studio-case-banner';
      gallery.prepend(cover);
    }else if(id==='space'){
      const crop=document.createElement('img');
      crop.src='media/space.jpg';
      crop.alt='사이의 공간 · 콘크리트 건물의 기하학적 면';
      crop.className='studio-case-crop';
      gallery.append(crop);
    }
    detail.querySelector('[data-case-text]').innerHTML=project.story.map((text,index)=>`<section><h2>${index?'매체 적용':'디자인 접근'}</h2><p>${text}</p></section>`).join('');
    const next=detail.querySelector('[data-case-next]');
    next.href=`case.html?id=${project.next}`;
    next.textContent=`다음 작업 · ${projects[project.next].title} ↗`;
  }
}

{
  const title = document.querySelector('[data-typewriter]');
  const trail = document.querySelector('[data-image-trail]');
  const motion = matchMedia('(prefers-reduced-motion: no-preference)');
  if (title && motion.matches && 'Segmenter' in Intl) {
    const phrase = title.textContent.trim();
    const letters = [...new Intl.Segmenter('ko',{granularity:'grapheme'}).segment(phrase)].map(({segment})=>segment);
    const typed = document.createElement('span');
    typed.setAttribute('aria-hidden','true');
    title.setAttribute('aria-label',phrase);
    title.replaceChildren(typed);
    let displayed = 0;
    const timer = setInterval(() => {
      if (!motion.matches || displayed === letters.length) {
        title.textContent = phrase;
        title.removeAttribute('aria-label');
        clearInterval(timer);
        return;
      }
      typed.textContent += letters[displayed++];
    }, 44);
  }
  if (trail) {
    const source = [...trail.querySelectorAll('.project img')].map(img=>img.getAttribute('src'));
    const fine = matchMedia('(hover:hover) and (pointer:fine)');
    let x, y, next = 0, lastAt = 0;
    trail.addEventListener('pointermove', event => {
      if (!motion.matches || !fine.matches || event.pointerType !== 'mouse') return;
      if (performance.now() - lastAt < 69 || Math.hypot(event.clientX - x,event.clientY - y) < 72) return;
      x = event.clientX; y = event.clientY; lastAt = performance.now();
      const shot = document.createElement('img');
      shot.className = 'project-trace';
      shot.src = source[next++ % source.length];
      shot.alt = '';
      shot.setAttribute('aria-hidden','true');
      shot.style.left = x + 'px';
      shot.style.top = y + 'px';
      document.body.append(shot);
      const fade = shot.animate([
        {opacity:0,transform:'translate(-50%,-50%) scale(.75) rotate(-7deg)'},
        {opacity:.90,transform:'translate(-47%,-54%) scale(1) rotate(3deg)',offset:.2},
        {opacity:0,transform:'translate(-28%,-86%) scale(.93) rotate(8deg)'}
      ], {duration:650,easing:'cubic-bezier(.18,.55,.36,1)'});
      fade.finished.then(()=>shot.remove(),()=>shot.remove());
    }, {passive:true});
  }
}
