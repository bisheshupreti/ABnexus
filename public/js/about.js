import {tex} from './math-ui.js';
document.querySelectorAll('[data-about-math]').forEach(el=>el.innerHTML=tex(el.dataset.aboutMath,true));
const points=[];for(let i=0;i<=120;i++){const x=.5+1.6*i/120,y=x*x*x-x-2;points.push(`${30+(x-.5)*237.5},${180-y*30}`);}
document.querySelector('#about-curve').setAttribute('d','M'+points.join(' L'));
document.querySelector('#about-root').setAttribute('cx',String(30+(1.5213797068045676-.5)*237.5));
