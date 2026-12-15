'use strict';
const $ = (selector, root=document) => root.querySelector(selector);
const dictionary = {
  ne: {
    language:'भाषा / Language', eyebrow:'RETAIL तथा HOSPITALITY MANAGEMENT',
    headline:'बिक्री, स्टक र व्यवसाय — एउटै ठाउँमा।',
    intro:'इन्टरनेट नभए पनि चल्ने POS। कारोबार यसै डिभाइसमा सुरक्षित हुन्छ।',
    cartTotal:'जम्मा रकम', cartItems:'कार्टका सामान', pendingSales:'सिंक हुन बाँकी बिक्री',
    products:'सामानहरू', search:'सामान वा बारकोड खोज्नुहोस्', currentBill:'हालको बिल',
    choose:'सुरु गर्न सामान छान्नुहोस्।', payment:'भुक्तानी', checkout:'यस डिभाइसमा बिक्री सुरक्षित गर्नुहोस्',
    sync:'बाँकी बिक्री Sync गर्नुहोस्', recentSales:'हालका बिक्रीहरू', noSales:'अहिलेसम्म बिक्री छैन।',
    checking:'जडान जाँच हुँदैछ', online:'अनलाइन', offline:'अफलाइन · स्थानीय POS',
    onlineState:'● जडान भयो · Cloud Sync सेवा सेटअप हुन बाँकी',
    offlineState:'● अफलाइन · डाटा स्थानीय रूपमा सुरक्षित हुँदैछ',
    saved:'बिक्री यस डिभाइसमा सुरक्षित भयो। इन्टरनेट आएपछि Sync गर्नुहोस्।',
    noInternet:'इन्टरनेट छैन। बिक्री स्थानीय रूपमा सुरक्षित छ।',
    notConfigured:'Cloud API जोडिएको छैन। स्थानीय बिक्री सुरक्षित छन्।',
    stock:'स्टक', paymentCash:'नगद / Cash', paymentQR:'QR', paymentCard:'कार्ड / Card',
    paymentCredit:'उधारो / Credit', remove:'हटाउनुहोस्', qty:'परिमाण',
    hardwareTitle:'POS Hardware Station',hardwareIntro:'एउटै POS स्टेशनमा आवश्यक उपकरणहरू जडान र व्यवस्थापन गर्नुहोस्।',setupRequired:'सेटअप आवश्यक',notConfigured:'जडान पुष्टि भएको छैन',touchscreen:'Touchscreen POS Terminal',touchscreenDesc:'मुख्य कम्प्युटर र टच डिस्प्ले',barcodeScanner:'Barcode Scanner',scannerDesc:'USB / Bluetooth · Keyboard-wedge support',receiptPrinter:'Thermal Receipt Printer',printerDesc:'58mm / 80mm · ESC/POS compatible',cashDrawer:'Cash Drawer',drawerDesc:'Printer-kick वा supported interface',cardReader:'Card / QR Payment Terminal',readerDesc:'Payment provider अनुसार integration',ups:'UPS Power Backup',upsDesc:'बिजुली जाँदा POS सुरक्षित राख्न',scannerTest:'Barcode Scanner Input',scannerTestDesc:'USB/Bluetooth scanner ले यो बाकसमा barcode टाइप गरेर Enter पठाउन सक्छ।',scanAdd:'Scan गरेर सामान थप्नुहोस्',hardwareNote:'नोट: उपकरणको वास्तविक जडान र Cash Drawer / Thermal Printer को सीधा नियन्त्रणका लागि OS driver वा स्थानीय Hardware Bridge चाहिन्छ। यो पेजले जडान भएको भनेर झूटो स्थिति देखाउँदैन.',scannerPlaceholder:'Scan barcode here / यहाँ Scan गर्नुहोस्',scanFound:'सामान कार्टमा थपियो।',scanUnknown:'यो barcode नमुना सामानमा भेटिएन। वास्तविक Product Catalog जोड्न बाँकी छ.',
    demo:'नमुना सामान', emptyCart:'कार्ट खाली छ।', localInvoice:'स्थानीय बिल',
    pending:'सिंक बाँकी', error:'त्रुटि भयो। कृपया फेरि प्रयास गर्नुहोस्।'
  },
  en: {
    language:'Language / भाषा', eyebrow:'RETAIL & HOSPITALITY MANAGEMENT',
    headline:'Sales, stock and business — together.',
    intro:'Offline-first POS. Transactions are saved on this device until synchronization is available.',
    cartTotal:'Cart total', cartItems:'Items in cart', pendingSales:'Pending offline sales',
    products:'Products', search:'Search product or barcode', currentBill:'Current bill',
    choose:'Choose a product to start.', payment:'Payment', checkout:'Save sale on this device',
    sync:'Sync pending sales', recentSales:'Recent sales', noSales:'No sales yet.',
    checking:'Checking connection', online:'Online', offline:'Offline · local POS',
    onlineState:'● Connected · Cloud sync service not configured yet',
    offlineState:'● Offline · Saving data locally',
    saved:'Sale saved on this device. Sync when internet is available.',
    noInternet:'No internet connection. Sales remain stored locally.',
    notConfigured:'Cloud API is not connected. Local sales are preserved.',
    stock:'Stock', paymentCash:'Cash', paymentQR:'QR', paymentCard:'Card',
    paymentCredit:'Credit', remove:'Remove', qty:'Qty',
    hardwareTitle:'POS Hardware Station',hardwareIntro:'Connect and manage the devices used at your checkout counter.',setupRequired:'Setup required',notConfigured:'Connection not verified',touchscreen:'Touchscreen POS Terminal',touchscreenDesc:'Main computer and touch display',barcodeScanner:'Barcode Scanner',scannerDesc:'USB / Bluetooth · Keyboard-wedge support',receiptPrinter:'Thermal Receipt Printer',printerDesc:'58mm / 80mm · ESC/POS compatible',cashDrawer:'Cash Drawer',drawerDesc:'Printer-kick or supported interface',cardReader:'Card / QR Payment Terminal',readerDesc:'Integration depends on payment provider',ups:'UPS Power Backup',upsDesc:'Protect the POS during power interruptions',scannerTest:'Barcode Scanner Input',scannerTestDesc:'A USB/Bluetooth scanner can type a barcode into this field and send Enter.',scanAdd:'Scan and add product',hardwareNote:'Note: Direct printer and cash-drawer control requires an operating-system driver or local hardware bridge. This page does not falsely report devices as connected.',scannerPlaceholder:'Scan barcode here',scanFound:'Product added to cart.',scanUnknown:'Barcode not found in sample products. Connect the real product catalog to use it.',
    demo:'Sample product', emptyCart:'Your cart is empty.', localInvoice:'Local invoice',
    pending:'Pending sync', error:'Something went wrong. Please try again.'
  }
};
let language = localStorage.getItem('nbp-language') === 'en' ? 'en' : 'ne';
const t = key => dictionary[language][key] || key;
const demoProducts = [
  {id:1,name:{ne:'चामल ५ केजी',en:'Rice 5kg'},sku:'RICE-5',barcode:'890100000001',price:850,stock:20},
  {id:2,name:{ne:'खाने तेल १ लिटर',en:'Cooking Oil 1L'},sku:'OIL-1',barcode:'890100000002',price:290,stock:35},
  {id:3,name:{ne:'मिनरल वाटर १ लिटर',en:'Mineral Water 1L'},sku:'WATER-1',barcode:'890100000003',price:35,stock:100},
  {id:4,name:{ne:'चाउचाउ',en:'Instant Noodles'},sku:'NOODLE',barcode:'890100000004',price:25,stock:80}
];
let products = demoProducts;
let cart = [];
const money = n => 'NPR ' + Number(n).toLocaleString(language==='ne'?'ne-NP':'en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
const uuid = () => crypto.randomUUID ? crypto.randomUUID() : Date.now()+'-'+Math.random().toString(16).slice(2);
const dbPromise = new Promise((resolve,reject)=>{
  if (!('indexedDB' in window)) { reject(new Error('IndexedDB unavailable')); return; }
  const request=indexedDB.open('nepal-biz-pro',2);
  request.onupgradeneeded=()=>{
    const db=request.result;
    if(!db.objectStoreNames.contains('sales')) db.createObjectStore('sales',{keyPath:'uuid'});
    if(!db.objectStoreNames.contains('products')) db.createObjectStore('products',{keyPath:'id'});
  };
  request.onsuccess=()=>resolve(request.result);
  request.onerror=()=>reject(request.error);
});
function applyLanguage(){
  document.documentElement.lang=language;
  document.querySelectorAll('[data-i18n]').forEach(el=>{el.textContent=t(el.dataset.i18n);});
  document.querySelectorAll('[data-i18n-placeholder]').forEach(el=>{el.placeholder=t(el.dataset.i18nPlaceholder);});
  $('#language').value=language;
  $('#payment').options[0].text=t('paymentCash');
  $('#payment').options[1].text=t('paymentQR');
  $('#payment').options[2].text=t('paymentCard');
  $('#payment').options[3].text=t('paymentCredit');
  $('#scannerInput').placeholder=t('scannerPlaceholder');
  renderProducts(); renderCart(); renderHistory(); updateNetwork();
}
function setText(el, value){el.textContent=value;}
async function getSales(){
  const db=await dbPromise;
  return new Promise((resolve,reject)=>{
    const req=db.transaction('sales','readonly').objectStore('sales').getAll();
    req.onsuccess=()=>resolve(req.result||[]); req.onerror=()=>reject(req.error);
  });
}
async function storeSale(sale){
  const db=await dbPromise;
  return new Promise((resolve,reject)=>{
    const tx=db.transaction('sales','readwrite');
    tx.objectStore('sales').add(sale);
    tx.oncomplete=()=>resolve(); tx.onerror=()=>reject(tx.error); tx.onabort=()=>reject(tx.error);
  });
}
function renderProducts(){
  const query=$('#search').value.trim().toLocaleLowerCase();
  const host=$('#products'); host.replaceChildren();
  products.filter(p=>(p.name[language]+' '+p.sku).toLocaleLowerCase().includes(query))
    .forEach(p=>{
      const button=document.createElement('button'); button.type='button'; button.className='product';
      const name=document.createElement('b'); name.textContent=p.name[language];
      const meta=document.createElement('small'); meta.textContent=p.sku+' · '+t('stock')+' '+p.stock;
      const price=document.createElement('strong'); price.textContent=money(p.price);
      button.append(name,meta,price); button.addEventListener('click',()=>addToCart(p.id)); host.append(button);
    });
}
function addToCart(id){
  const product=products.find(p=>p.id===id); if(!product)return;
  const line=cart.find(x=>x.id===id);
  if(line) line.qty+=1; else cart.push({...product,qty:1});
  renderCart();
}
function renderCart(){
  const host=$('#cart'); host.replaceChildren();
  if(!cart.length){const p=document.createElement('p');p.className='muted';p.textContent=t('choose');host.append(p);}
  cart.forEach(item=>{
    const row=document.createElement('div');row.className='line cart-line';
    const info=document.createElement('span');info.textContent=item.name[language]+' × '+item.qty;
    const amount=document.createElement('b');amount.textContent=money(item.price*item.qty);
    const remove=document.createElement('button');remove.type='button';remove.className='remove-item';remove.textContent='−';
    remove.setAttribute('aria-label',t('remove')+' '+item.name[language]);
    remove.addEventListener('click',()=>{if(item.qty>1)item.qty--;else cart=cart.filter(x=>x.id!==item.id);renderCart();});
    row.append(info,amount,remove);host.append(row);
  });
  const total=cart.reduce((sum,item)=>sum+item.price*item.qty,0);
  setText($('#total'),money(total)); setText($('#count'),cart.reduce((sum,item)=>sum+item.qty,0));
}
async function renderHistory(){
  try{
    const sales=(await getSales()).sort((a,b)=>b.createdAt.localeCompare(a.createdAt));
    setText($('#pending'),sales.filter(s=>s.status==='pending').length);
    const host=$('#history');host.replaceChildren();
    if(!sales.length){host.textContent=t('noSales');return;}
    sales.slice(0,10).forEach(s=>{
      const row=document.createElement('div');row.className='line';
      const left=document.createElement('span');left.textContent=s.invoice+' · '+new Date(s.createdAt).toLocaleString();
      const right=document.createElement('b');right.textContent=money(s.total)+' · '+t('pending');
      row.append(left,right);host.append(row);
    });
  }catch(error){setText($('#history'),t('error'));console.error(error);}
}
async function checkout(){
  if(!cart.length)return;
  const total=cart.reduce((sum,item)=>sum+item.price*item.qty,0);
  const sale={uuid:uuid(),invoice:'LOCAL-'+Date.now(),createdAt:new Date().toISOString(),
    payment:$('#payment').value,total,
    items:cart.map(item=>({productId:item.id,name:item.name[language],sku:item.sku,qty:item.qty,price:item.price})),
    status:'pending'};
  try{
    await storeSale(sale);cart=[];renderCart();setText($('#message'),t('saved'));await renderHistory();
  }catch(error){console.error(error);setText($('#message'),t('error'));}
}
async function syncPending(){
  if(!navigator.onLine){setText($('#message'),t('noInternet'));return;}
  // Cloud endpoint intentionally remains disabled until authenticated tenant-aware sync is deployed.
  setText($('#message'),t('notConfigured'));
}
function updateNetwork(){
  const online=navigator.onLine;
  $('#net').style.background=online?'#3bc28b':'#e6a23c';
  setText($('#netText'),online?t('online'):t('offline'));
  setText($('#syncState'),online?t('onlineState'):t('offlineState'));
}
$('#language').addEventListener('change',event=>{
  language=event.target.value==='en'?'en':'ne';
  localStorage.setItem('nbp-language',language);applyLanguage();
});
$('#search').addEventListener('input',renderProducts);
$('#checkout').addEventListener('click',checkout);
$('#sync').addEventListener('click',syncPending);
function scanBarcode(){
  const field=$('#scannerInput'); const code=field.value.trim(); if(!code)return;
  const product=products.find(p=>p.sku.toLowerCase()===code.toLowerCase() || String(p.id)===code || (p.barcode && p.barcode===code));
  if(product){addToCart(product.id);setText($('#hardwareMessage'),t('scanFound'));}
  else setText($('#hardwareMessage'),t('scanUnknown'));
  field.value='';field.focus();
}
$('#scanBarcode').addEventListener('click',scanBarcode);
$('#scannerInput').addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();scanBarcode();}});
window.addEventListener('online',updateNetwork);
window.addEventListener('offline',updateNetwork);
if('serviceWorker' in navigator) navigator.serviceWorker.register('./sw.js').catch(console.error);
applyLanguage();
