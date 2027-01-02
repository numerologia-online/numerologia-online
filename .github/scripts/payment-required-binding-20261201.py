"""Apply narrowly scoped required payment binding to the deployed checkout sources.
Run only against a fresh private copy of the currently deployed files.
No network, database access, or deployment is performed by this script.
"""
from pathlib import Path
import sys

def replace_once(text, old, new):
    if text.count(old) != 1:
        raise RuntimeError("Unexpected source: " + old[:100])
    return text.replace(old, new, 1)

def transform(root):
    root = Path(root)
    payment = root / "wallet-real-payment.php"
    wallet = root / "wallet-real.php"
    ui = root / "account-browser.js"
    p, w, j = (f.read_text() for f in (payment, wallet, ui))
    p = replace_once(p,
        "            if($smart)$key=($savedId===null?'smart-':'saved-').substr(hash('sha256',$key),0,58);",
        """            // New checkout explicitly records consent; cached clients retain their original
            // optional checkout and idempotence keys until they refresh.
            $bind=($body['bind_payment_method']??null)===true;
            if($bind && (!$smart || $savedId!==null))
                throw new InvalidArgumentException('REAL_UNSUPPORTED_PAYMENT_METHOD');
            if($smart)$key=($savedId!==null?'saved-':($bind?'bind-':'smart-')).substr(hash('sha256',$key),0,58);""")
    p = replace_once(p, "            unset($payload['save_payment_method']);",
        """            if(str_starts_with((string)($topup['request_key']??''),'bind-'))
                $payload['save_payment_method']=true;
            else unset($payload['save_payment_method']);""")
    p = replace_once(p,
        """if(!is_string($code)||!in_array($code,['club_month','school_week'],true))
                throw new InvalidArgumentException('INVALID_SUBSCRIPTION');
            naRealWalletCancelSubscription""",
        """if(!is_string($code)||!in_array($code,['club_month','school_week','wallet_saved_method'],true))
                throw new InvalidArgumentException('INVALID_SUBSCRIPTION');
            naRealWalletCancelSubscription""")
    w = replace_once(w,
        "if(!in_array($code,['club_month','school_week'],true))\n        throw new InvalidArgumentException('INVALID_SUBSCRIPTION');\n    // Serialize consent revocation",
        "if(!in_array($code,['club_month','school_week','wallet_saved_method'],true))\n        throw new InvalidArgumentException('INVALID_SUBSCRIPTION');\n    // Serialize consent revocation")
    w = replace_once(w, "if (str_starts_with((string)$saved['request_key'],'smart-')) {",
        """if (str_starts_with((string)$saved['request_key'],'smart-')
            || str_starts_with((string)$saved['request_key'],'bind-')) {""")
    w = replace_once(w, "in_array($method['type'] ?? null, ['bank_card','yoo_money'], true)",
        "in_array($method['type'] ?? null, ['bank_card','yoo_money','sbp','sberbank','tinkoff_bank','mir_pay','alfabank'], true)")
    w = replace_once(w, """            if (($method['saved'] ?? null) === true""",
        """            // A delayed callback from an older checkout must not restore a removed method.
            $revocation=$db->prepare("SELECT cancelled_at FROM numi_subscription_settings
                WHERE account_id=? AND product_code='wallet_saved_method' FOR UPDATE");
            $revocation->execute([$accountId]);
            $cancelled=$revocation->fetchColumn();
            $freshConsent=!is_string($cancelled) ||
                (is_string($saved['created_at']??null) && strcmp($saved['created_at'],$cancelled)>0);
            if ($freshConsent && ($method['saved'] ?? null) === true""")
    j = replace_once(j,
        '  savedChoice.append(savedInput,document.createTextNode(" Использовать сохранённый способ оплаты"));',
        """  savedChoice.append(savedInput,document.createTextNode(" Использовать сохранённый способ оплаты"));
  const bindingChoice=document.createElement("label");
  bindingChoice.hidden=true;
  const bindingInput=document.createElement("input");bindingInput.type="checkbox";
  bindingChoice.append(bindingInput,document.createTextNode(" Согласна сохранить способ оплаты в ЮKassa для следующих платежей"));
  const bindingNote=document.createElement("small");
  bindingNote.textContent="Подписка и регулярные списания не включаются. Для каждого пополнения вы подтверждаете сумму. Сохранённый способ можно удалить здесь.";
  bindingNote.style.cssText="display:block;font-size:12px;font-weight:400;margin:5px 0";
  bindingChoice.append(bindingNote);
  const removeSaved=document.createElement("button");removeSaved.type="button";
  removeSaved.className="numi-wallet-small";removeSaved.textContent="Удалить сохранённый способ оплаты";removeSaved.hidden=true;
  removeSaved.addEventListener("click",async()=>{
    if(!current||topupSubmitting||!savedMethodVersion)return;
    const accountId=current.id;
    removeSaved.disabled=true;
    try{
      const result=await request("subscription_cancel",{product_code:"wallet_saved_method"});
      if(current?.id!==accountId)return;
      if(result.payment_method_unlinked!==true)throw new Error("Не удалось удалить сохранённый способ оплаты.");
      savedInput.checked=false;savedMethodVersion=null;bindingInput.checked=false;
      savedChoice.hidden=true;removeSaved.hidden=true;updateTopupAction();
      await refreshWalletBadge();
    }catch(error){if(current?.id===accountId)topupMessage(error?.message||"Не удалось удалить сохранённый способ оплаты.");}
    finally{removeSaved.disabled=false;}
  });""")
    j = replace_once(j, "    const value=Number(amountInput.value);\n    pay.textContent=",
        """    const value=Number(amountInput.value);
    const reusing=Boolean(savedInput.checked&&savedMethodVersion);
    bindingChoice.hidden=walletMode!=="live"||!ownerSmartCheckout||reusing;
    bindingInput.required=!bindingChoice.hidden;
    removeSaved.hidden=!ownerSmartCheckout||!savedMethodVersion;
    pay.textContent=""")
    j = replace_once(j,
        "  walletForm.append(amountLabel,receiptLabel,methodGroup,savedChoice,pay);",
        "  walletForm.append(amountLabel,receiptLabel,methodGroup,savedChoice,removeSaved,bindingChoice,pay);")
    j = replace_once(j,
        '    if(walletMode==="live"){\n      payload.payment_method=(method==="smart"||method==="saved")?"bank_card":method;',
        '    if(walletMode==="live"){\n      if(method==="smart")payload.bind_payment_method=bindingInput.checked===true;\n      payload.payment_method=(method==="smart"||method==="saved")?"bank_card":method;')
    j = replace_once(j,
        '    const keyName="numi-topup-request-"+walletMode+"-"+method+"-"+amount+(method==="saved"?"-"+savedMethodVersion:"");',
        '    const keyName="numi-topup-request-"+walletMode+"-"+method+"-"+amount+(method==="saved"?"-"+savedMethodVersion:method==="smart"?"-bind-v1":"");')
    j = replace_once(j,
        '    const abort=new AbortController();\n    const timeout=setTimeout(()=>abort.abort(),28000);',
        '    if(method==="smart"&&!bindingInput.checked){bindingInput.reportValidity();return;}\n    const abort=new AbortController();\n    const timeout=setTimeout(()=>abort.abort(),28000);')
    j = replace_once(j, 'amountInput.disabled=receiptInput.disabled=methodGroup.disabled=savedInput.disabled=true;',
        'amountInput.disabled=receiptInput.disabled=methodGroup.disabled=savedInput.disabled=bindingInput.disabled=removeSaved.disabled=true;')
    j = replace_once(j, 'amountInput.disabled=receiptInput.disabled=methodGroup.disabled=savedInput.disabled=false;',
        'amountInput.disabled=receiptInput.disabled=methodGroup.disabled=savedInput.disabled=bindingInput.disabled=removeSaved.disabled=false;')
    j = replace_once(j, "      if(nextSavedMethod!==savedMethodVersion)savedInput.checked=false;",
        "      if(nextSavedMethod!==savedMethodVersion){savedInput.checked=false;bindingInput.checked=false;}")
    for path, data in ((payment,p),(wallet,w),(ui,j)):
        path.write_text(data)

if __name__ == "__main__":
    transform(sys.argv[1])
