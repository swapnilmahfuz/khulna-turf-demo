import test from 'node:test';
import assert from 'node:assert/strict';
import {addProduct,updateProduct,retailTotals,completeSale,saleReceiptText,METHODS} from '../domain.js';
const mk=()=>({products:[{id:1,name:'Club jersey',category:'Apparel',price:850,stock:24,icon:'♜'},{id:2,name:'Water bottle',category:'Other',price:120,stock:3,icon:'◉'}],sales:[]});
const NOW=Date.parse('2026-12-01T10:00:00Z');

test('Owner can add a product with name, price, stock and optional category',()=>{
  const st=mk();const p=addProduct(st,{name:'  Hoodie ',category:'',price:1500,stock:5});
  assert.equal(p.id,3);assert.equal(p.name,'Hoodie');assert.equal(p.category,'Other');assert.equal(p.price,1500);assert.equal(p.stock,5);assert.equal(st.products.length,3);
});
test('product validation: name, whole-taka price ≥ 1, whole stock ≥ 0, no duplicate names',()=>{
  const st=mk();
  for(const bad of [{name:'',price:10,stock:1},{name:'x'.repeat(61),price:10,stock:1},{name:'A',price:0,stock:1},{name:'A',price:-5,stock:1},{name:'A',price:10.5,stock:1},{name:'A',price:NaN,stock:1},{name:'A',price:10,stock:-1},{name:'A',price:10,stock:1.5}])
    assert.throws(()=>addProduct(st,bad),undefined,JSON.stringify(bad));
  assert.throws(()=>addProduct(st,{name:'club JERSEY',price:10,stock:1}),/already exists/);
  assert.equal(st.products.length,2);
});
test('price and stock of an existing product can be changed, with the same validation',()=>{
  const st=mk();updateProduct(st,1,{price:900,stock:20});assert.equal(st.products[0].price,900);assert.equal(st.products[0].stock,20);
  assert.throws(()=>updateProduct(st,1,{price:0,stock:1}));assert.throws(()=>updateProduct(st,9,{price:5,stock:1}),/not found/);assert.equal(st.products[0].price,900);
});
test('retail discount: whole taka, ≥ 0, and the total must stay above zero',()=>{
  assert.deepEqual(retailTotals(1000,0),{subtotal:1000,discount:0,total:1000});
  assert.deepEqual(retailTotals(1000,999),{subtotal:1000,discount:999,total:1});
  for(const d of [-1,1000,1500,1.5,NaN])assert.throws(()=>retailTotals(1000,d),undefined,String(d));
});
test('a sale snapshots name and price, deducts stock, applies the discount and gets a unique id',()=>{
  const st=mk();
  const s1=completeSale(st,[{id:1,qty:2},{id:2,qty:1}],{discount:100,method:'bKash',now:NOW});
  assert.equal(s1.subtotal,1820);assert.equal(s1.discount,100);assert.equal(s1.total,1720);assert.equal(s1.method,'bKash');assert.equal(s1.date,'2026-12-01');
  assert.deepEqual(s1.items.map(i=>[i.name,i.price,i.qty,i.line]),[['Club jersey',850,2,1700],['Water bottle',120,1,120]]);
  assert.equal(st.products[0].stock,22);assert.equal(st.products[1].stock,2);assert.equal(st.sales.length,1);
  st.products[0].price=999;assert.equal(st.sales[0].items[0].price,850); // later price change does not alter the sale
  const s2=completeSale(st,[{id:1,qty:1}],{method:'Cash',now:NOW});assert.notEqual(s1.id,s2.id);assert.equal(s2.discount,0);
});
test('a failed sale changes nothing (stock, sales)',()=>{
  const st=mk();
  assert.throws(()=>completeSale(st,[{id:2,qty:4}],{method:'Cash',now:NOW}),/Insufficient stock/);
  assert.throws(()=>completeSale(st,[{id:1,qty:1}],{discount:850,method:'Cash',now:NOW}),/less than/);
  assert.throws(()=>completeSale(st,[{id:1,qty:1}],{discount:NaN,method:'Cash',now:NOW}));
  assert.throws(()=>completeSale(st,[{id:1,qty:1}],{method:'Crypto',now:NOW}),/payment method/);
  assert.throws(()=>completeSale(st,[],{method:'Cash',now:NOW}),/Add a product/);
  assert.equal(st.products[0].stock,24);assert.equal(st.products[1].stock,3);assert.equal(st.sales.length,0);
});
test('sale receipt text lists items, discount and total',()=>{
  const st=mk();const s=completeSale(st,[{id:1,qty:2}],{discount:100,method:'Cash',now:NOW});const t=saleReceiptText(s);
  assert.match(t,/Club jersey × 2 = ৳1,700/);assert.match(t,/Discount −৳100/);assert.match(t,/Total ৳1,600 · Cash/);
  assert.ok(METHODS.includes('Cash'));
});
