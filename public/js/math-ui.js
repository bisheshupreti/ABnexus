import {parse} from './numerics.js';
export const escapeHTML=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
export function tex(source,display=false){if(!source)return '';try{return window.katex?window.katex.renderToString(String(source),{displayMode:display,throwOnError:false,trust:false,strict:'warn',maxExpand:500,maxSize:10,output:'htmlAndMathml'}):escapeHTML(source);}catch{return escapeHTML(source);}}
export function richText(source){const parts=String(source??'').split(/(\\\[[\s\S]*?\\\]|\\\([\s\S]*?\\\))/g);return parts.map(p=>p.startsWith('\\[')?tex(p.slice(2,-2),true):p.startsWith('\\(')?tex(p.slice(2,-2)):escapeHTML(p).replace(/\n/g,'<br>')).join('');}
function astTeX(a,parent=0){const op=a[0],prec={'+':1,'-':1,'*':2,'/':2,neg:3,'^':4}[op]??5;let s;
 if(op==='n')s=a[1]===Math.PI?'\\pi':a[1]===Math.E?'e':String(a[1]);
 else if(op==='x')s='x';else if(op==='neg')s='-'+astTeX(a[1],3);
 else if(op==='fn'){const v=astTeX(a[2]);s=a[1]==='sqrt'?`\\sqrt{${v}}`:a[1]==='abs'?`\\left|${v}\\right|`:`\\${{asin:'arcsin',acos:'arccos',atan:'arctan',log:'ln'}[a[1]]||a[1]}\\left(${v}\\right)`;}
 else if(op==='/')s=`\\frac{${astTeX(a[1])}}{${astTeX(a[2])}}`;
 else if(op==='^')s=`{${astTeX(a[1],5)}}^{${astTeX(a[2])}}`;
 else s=astTeX(a[1],prec)+({'*':'\\,','-':'-','+':'+'}[op])+astTeX(a[2],op==='-'?prec+1:prec);
 return prec<parent&&op!=='/'?`\\left(${s}\\right)`:s;
}
export function equationTeX(source){try{return astTeX(parse(source));}catch{return null;}}
export function equationHTML(source,display=false){const t=equationTeX(source);return t?tex(t+'=0',display):escapeHTML(source);}
export const rootFormula={bisection:'x_n=\\frac{a_n+b_n}{2}',newton:"x_{n+1}=x_n-\\frac{f(x_n)}{f'(x_n)}",false_position:'x_n=a_n-\\frac{f(a_n)(b_n-a_n)}{f(b_n)-f(a_n)}'};
