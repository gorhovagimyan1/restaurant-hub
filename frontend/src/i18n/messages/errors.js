// Friendly messages for things that go wrong outside a screen's own handling:
// no connection, a server crash, a bug in the page, a page updated mid-visit.
export default {
  en: {
    offline: "Can't reach OrderRest. Check your internet connection and try again.",
    timeout: 'This is taking too long. Check your connection and try again.',
    server: 'Something went wrong on our side. Please try again in a moment.',
    unexpected: 'Something went wrong. Please try again, or reload the page.',
    reload: 'Reload',
    dismiss: 'Dismiss',
  },
  ru: {
    offline: 'Нет связи с OrderRest. Проверьте интернет и попробуйте ещё раз.',
    timeout: 'Это занимает слишком много времени. Проверьте подключение и попробуйте ещё раз.',
    server: 'Что-то пошло не так на нашей стороне. Попробуйте ещё раз через минуту.',
    unexpected: 'Что-то пошло не так. Попробуйте ещё раз или обновите страницу.',
    reload: 'Обновить',
    dismiss: 'Закрыть',
  },
  hy: {
    offline: 'OrderRest-ի հետ կապ չկա։ Ստուգեք ինտերնետը և կրկին փորձեք։',
    timeout: 'Սա շատ երկար է տևում։ Ստուգեք կապը և կրկին փորձեք։',
    server: 'Մեր կողմից ինչ-որ բան սխալ գնաց։ Խնդրում ենք կրկին փորձել մի փոքր ուշ։',
    unexpected: 'Ինչ-որ բան սխալ գնաց։ Կրկին փորձեք կամ թարմացրեք էջը։',
    reload: 'Թարմացնել',
    dismiss: 'Փակել',
  },
}
