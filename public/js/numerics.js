// ABnexus numerical engine. No eval(), Function(), or external solver library.
export const columns = {
  bisection: ['a','b','fa','fb','x','fx','error'],
  false_position: ['a','b','fa','fb','x','fx','error'],
  newton: ['x','fx','dfx','x_next','fx_next','error']
};
const functions = new Set(['sin','cos','tan','asin','acos','atan','sqrt','log','ln','exp','abs']);
export function parse(source) {
  if (typeof source !== 'string' || source.length > 240) throw Error('Use an expression of at most 240 characters.');
  let s = source.toLowerCase().replace(/\s+/g,'').replace(/−/g,'-').replace(/×/g,'*').replace(/÷/g,'/').replace(/²/g,'^2').replace(/³/g,'^3').replace(/\*\*/g,'^');
  if (s.includes('=')) { const p=s.split('='); if(p.length!==2||!p[0]||!p[1]) throw Error('Use one equation, such as x^3-x-2=0.'); s=`(${p[0]})-(${p[1]})`; }
  const t=[]; let i=0;
  while(i<s.length) {
    const n=s.slice(i).match(/^(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?/);
    const id=s.slice(i).match(/^[a-z_]+/);
    if(n){t.push({type:'n',value:Number(n[0])});i+=n[0].length;}
    else if(id){t.push({type:'id',value:id[0]});i+=id[0].length;}
    else if('+-*/^()'.includes(s[i]))t.push({type:s[i++]});
    else throw Error('Unsupported symbol. Use x, numbers, + - * / ^ and supported functions.');
  }
  let p=0,depth=0; const is=v=>t[p]?.type===v;
  const take=v=>{if(!is(v))throw Error(`Expected ${v}. Use * for multiplication, e.g. 2*x.`);return t[p++];};
  function primary(){
    if(++depth>48)throw Error('Expression nesting is too deep.');
    let a;
    if(is('n'))a=['n',take('n').value];
    else if(is('id')){const n=take('id').value;if(n==='x')a=['x'];else if(n==='pi'||n==='e')a=['n',n==='pi'?Math.PI:Math.E];else {if(!functions.has(n))throw Error(`Unknown function: ${n}`);take('(');a=['fn',n,add()];take(')');}}
    else {take('(');a=add();take(')');} depth--;return a;
  }
  function power(){let a=primary();if(is('^')){p++;a=['^',a,unary()];}return a;}
  function unary(){if(is('+')){p++;return unary();}if(is('-')){p++;return ['neg',unary()];}return power();}
  function mul(){let a=unary();while(is('*')||is('/')){const op=t[p++].type;a=[op,a,unary()];}return a;}
  function add(){let a=mul();while(is('+')||is('-')){const op=t[p++].type;a=[op,a,mul()];}return a;}
  if(!t.length)throw Error('Enter an equation.'); const ast=add();if(p!==t.length)throw Error('Unexpected input. Use * for multiplication.');return ast;
}
export function dual(a,x){
  const op=a[0]; if(op==='n')return[a[1],0];if(op==='x')return[x,1];
  if(op==='neg'){const[v,d]=dual(a[1],x);return[-v,-d];}
  if(op==='fn'){
    const[v,d]=dual(a[2],x);
    switch(a[1]){
      case 'sin':return[Math.sin(v),Math.cos(v)*d];case 'cos':return[Math.cos(v),-Math.sin(v)*d];case 'tan':return[Math.tan(v),d/Math.cos(v)**2];
      case 'asin':return[Math.asin(v),d/Math.sqrt(1-v*v)];case 'acos':return[Math.acos(v),-d/Math.sqrt(1-v*v)];case 'atan':return[Math.atan(v),d/(1+v*v)];
      case 'sqrt':return[Math.sqrt(v),d/(2*Math.sqrt(v))];case 'log':case 'ln':return[Math.log(v),d/v];case 'exp':return[Math.exp(v),Math.exp(v)*d];case 'abs':return[Math.abs(v),v===0?NaN:Math.sign(v)*d];
    }
  }
  const[u,du]=dual(a[1],x),[v,dv]=dual(a[2],x);
  switch(op){case '+':return[u+v,du+dv];case '-':return[u-v,du-dv];case '*':return[u*v,du*v+u*dv];case '/':return[u/v,(du*v-u*dv)/(v*v)];case '^':return[Math.pow(u,v),dv===0?(v===0?0:v*Math.pow(u,v-1)*du):Math.pow(u,v)*(dv*Math.log(u)+v*du/u)];}
}
export function value(ast,x){const y=dual(ast,x)[0];if(!Number.isFinite(y))throw Error('Function is undefined or overflows at x = '+x);return y;}
export function normalize(input){
  const method=input.method;if(!columns[method])throw Error('Unknown method.');
  const equation=String(input.equation??'').trim();parse(equation);
  const num=(key,def)=>{const v=input[key]??def;if(v===''||typeof v==='boolean'||!Number.isFinite(Number(v)))throw Error('Enter a finite number for '+key);return Number(v);};
  const tolerance=num('tolerance',1e-6), max_iterations=num('max_iterations',100);
  if(tolerance<1e-12||tolerance>0.1)throw Error('Tolerance must be between 1e-12 and 0.1.');
  if(!Number.isInteger(max_iterations)||max_iterations<1||max_iterations>200)throw Error('Use 1–200 iterations.');
  const q={method,equation,tolerance,max_iterations};
  if(method==='newton'){q.x0=num('x0',1.5);q.derivative=String(input.derivative??'').trim();if(q.derivative)parse(q.derivative);if(Math.abs(q.x0)>1e8)throw Error('Initial guess is too large.');}
  else{q.a=num('a',1);q.b=num('b',2);if(!(q.a<q.b)||Math.max(Math.abs(q.a),Math.abs(q.b))>1e8)throw Error('Use a < b, with endpoints between -1e8 and 1e8.');}return q;
}
export function solve(raw){
  const q=normalize(raw),ast=parse(q.equation),df=q.derivative?parse(q.derivative):null;
  const r={method:q.method,input:q,columns:columns[q.method],rows:[],status:'max_iterations',root:null,residual:null,iterations:0,message:'Iteration limit reached; convergence was not established.'};
  const done=(x,fx)=>{r.root=x;r.residual=Math.abs(fx);r.iterations=r.rows.length;return r;};
  const success=(x,fx)=>{r.status='converged';r.message='Converged within the selected tolerance.';return done(x,fx);};
  try{
    if(q.method==='newton'){
      let x=q.x0;
      for(let n=1;n<=q.max_iterations;n++){
        const fx=value(ast,x),d=df?value(df,x):dual(ast,x)[1];
        if(fx===0){r.rows.push({n,x,fx,dfx:Number.isFinite(d)?d:null,x_next:x,fx_next:fx,error:0});return success(x,fx);}
        if(!Number.isFinite(d)||d===0)throw Error('Derivative is zero or undefined. Try another starting point.');
        const next=x-fx/d;if(!Number.isFinite(next)||Math.abs(next)>1e12)throw Error('Newton iteration diverged. Try another starting point.');
        const fnext=value(ast,next),error=Math.abs(next-x);r.rows.push({n,x,fx,dfx:d,x_next:next,fx_next:fnext,error});done(next,fnext);
        if(fnext===0||(error<=q.tolerance*Math.max(1,Math.abs(next))&&Math.abs(fnext)<=q.tolerance))return success(next,fnext);
        if(next===x)throw Error('Iteration stagnated before the residual tolerance was met.');x=next;
      }
    }else{
      let a=q.a,b=q.b,fa=value(ast,a),fb=value(ast,b),previous=null;
      if(fa===0||fb===0){const x=fa===0?a:b;r.rows.push({n:1,a,b,fa,fb,x,fx:0,error:0});return success(x,0);}
      if(Math.sign(fa)===Math.sign(fb))throw Error('The endpoints must have opposite signs: f(a) × f(b) < 0.');
      for(let n=1;n<=q.max_iterations;n++){
        if(q.method==='false_position'&&(!Number.isFinite(fb-fa)||fb===fa))throw Error('Secant denominator is zero or outside the finite range.');
        const x=q.method==='bisection'?a+(b-a)/2:a-fa/(fb-fa)*(b-a),fx=value(ast,x);
        const error=q.method==='bisection'?(b-a)/2:previous===null?b-a:Math.abs(x-previous);
        r.rows.push({n,a,b,fa,fb,x,fx,error});done(x,fx);
        if(fx===0||(error<=q.tolerance*Math.max(1,Math.abs(x))&&Math.abs(fx)<=q.tolerance))return success(x,fx);
        if(Math.sign(fa)!==Math.sign(fx)){b=x;fb=fx;}else{a=x;fa=fx;}previous=x;
      }
    }
  }catch(e){r.status='failed';r.message=e.message;}return r;
}
