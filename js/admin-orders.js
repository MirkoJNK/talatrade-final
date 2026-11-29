(() => {
  for (const form of document.querySelectorAll('form.api-order-status')) {
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const data = new FormData(form);
      const button = form.querySelector('button[type=submit]');
      let message = form.querySelector('[role=status]');
      if (!message) { message = document.createElement('p'); message.setAttribute('role','status'); form.append(message); }
      button.disabled = true; message.textContent = 'Updating…';
      try {
        await TalaTradeAPI.request('orders/' + encodeURIComponent(data.get('orderID')) + '/status', data.get('form_token'), {
          method: 'PATCH', headers: {'Content-Type':'application/json'}, body: JSON.stringify({status:data.get('status')})
        });
        window.location.reload();
      } catch (error) { message.textContent = error.message; button.disabled = false; }
    });
  }
})();
