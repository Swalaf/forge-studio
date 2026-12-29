<div class="field"><label for="sms-text">Your message</label><textarea id="sms-text" rows="5">Hi Ada, your order is ready to collect. Reply STOP to opt out.</textarea></div>
<div class="field-row">
    <div class="field"><label for="sms-people">People</label><input id="sms-people" type="number" min="1" value="1000"></div>
    <div class="field"><label for="sms-price">Your price per SMS part</label><input id="sms-price" type="number" min="0" step="0.0001" value="0.01"></div>
</div>
<div class="tool-result" aria-live="polite">
    <div><strong id="sms-parts"></strong>parts each</div>
    <div><strong id="sms-count"></strong>characters counted</div>
    <div><strong id="sms-left"></strong>left in this part</div>
    <div><strong id="sms-cost"></strong>total cost</div>
</div>
<p id="sms-note" style="font-size:13.5px;color:var(--muted);line-height:1.55" aria-live="polite"></p>
