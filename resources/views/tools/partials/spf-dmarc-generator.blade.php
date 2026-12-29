<div class="field"><label for="dns-domain">Your domain</label><input id="dns-domain" value="example.com" autocomplete="off" spellcheck="false"></div>
<div class="field"><label for="dns-includes">SPF names from your sending services (one per line)</label><textarea id="dns-includes" rows="2" placeholder="_spf.google.com" spellcheck="false"></textarea><div class="field-hint">Each service lists its name in its setup guide, after “include:”.</div></div>
<div class="field-row">
    <div class="field"><label for="dns-ips">Server IP addresses that send email (one per line)</label><textarea id="dns-ips" rows="2" placeholder="203.0.113.10" spellcheck="false"></textarea></div>
    <div class="field"><label for="dns-policy">When an email fails the check</label><select id="dns-policy"><option value="none">Only send me reports (start here)</option><option value="quarantine">Put it in spam</option><option value="reject">Refuse it</option></select></div>
</div>
<div class="field"><label for="dns-reports">Email address for reports</label><input id="dns-reports" type="email" placeholder="dmarc@example.com"></div>
<label style="display:flex;gap:9px;align-items:center;font-size:13.5px"><input id="dns-mx" type="checkbox"> My mail server (MX) also sends email</label>
<div class="table-scroll" aria-live="polite">
    <table class="plain-table">
        <thead><tr><th>Type</th><th>Name</th><th>Value</th></tr></thead>
        <tbody class="mono" style="font-size:13px;overflow-wrap:anywhere">
            <tr><td>TXT</td><td id="dns-spf-name"></td><td id="dns-spf"></td></tr>
            <tr><td>TXT</td><td id="dns-dmarc-name"></td><td id="dns-dmarc"></td></tr>
        </tbody>
    </table>
</div>
<p id="dns-note" style="font-size:13.5px;color:var(--bad-text);line-height:1.55" aria-live="polite"></p>
