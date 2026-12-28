# Põe na documentação da API um valor que existe para cada campo (examples.json): sem
# eles o ZAP inventa, e quase todo pedido para num 404.
def example($name): ($examples[0] + {userId: $victim, user_id: $victim, id: $victim})[$name // ""];

(.paths[][] | objects | .parameters[]? | select(example(.name) != null))
    |= (.example = example(.name) | .schema.example = .example)
| (.components.schemas[] | select(.properties != null) | .properties)
    |= with_entries(if example(.key) != null then .value.example = example(.key) else . end)
